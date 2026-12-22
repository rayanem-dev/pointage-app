<?php
/**
 * API d'administration JawlaDev : liste des clients et licences de cette application multisite (v1, lecture) et actions sur UN client (v2), pour la console https://jawladev.com/admin.
 * Séparée de tout le reste : ne touche ni à l'authentification, ni au compte de l'éditeur (ancien super admin, source de vérité), ni aux écrans. Aucune suppression.
 *   GET  /jawla-admin/v1/ping        → {"api":1,"app":"sijil","version":"…"}
 *   GET  /jawla-admin/v1/clients     → clients et licences (2000 au plus), sans mot de passe, utilisateur ni donnée métier.
 *   POST /jawla-admin/v1/evaluation  → {"nom","contact_email","jours"} : crée l'espace d'essai et envoie l'e-mail d'invitation (jamais de mot de passe).
 *   POST /jawla-admin/v1/licence     → {"id","action":"prolonger","jours"} | {"action":"fin","date"} | {"action":"suspendre"} | {"action":"reactiver"} | {"action":"convertir","type","fin","limite_utilisateurs"}
 * Signature : en-têtes X-JD-Time (±120 s), X-JD-Nonce (16 à 64 caractères hexadécimaux, usage unique, gardé 5 minutes), X-JD-Sig = hex(HMAC-SHA256(clé,
 * METHODE \n chemin_reçu \n heure \n nonce \n sha256_hex(corps))). Les actions exigent en plus X-JD-Idem (16 à 64 hexadécimaux) : une action déjà vue renvoie le même résultat sans rien refaire.
 * Clé : variable d'environnement JAWLA_ADMIN_KEY (ou « jawla_admin_key » de config.php, jamais dans le dépôt), 32 caractères au moins.
 * Réponses : 503 sans clé, 401 sans détail si la signature est mauvaise, 429 au-delà de 30 appels par minute ; actions : 400 corps invalide, 404 client inconnu, 409 action impossible, 422 valeur refusée.
 * Pas de CORS, jamais de cache. Les jetons, compteur, journaux et résultats d'actions sont des fichiers de data/jawla-admin/ ; seules les ACTIONS écrivent dans la base (annuaire des clients).
 */
final class JawlaAdmin {
    const TOLERANCE = 120; const NONCE_TTL = 300; const LIMITE_MINUTE = 30; const MAX_CLIENTS = 2000; const IDEM_JOURS = 60;
    /** @return array{0:int,1:?string} code HTTP et corps JSON (null = corps vide) */
    public static function repondre(string $methode, string $chemin, array $serveur, string $corps, ?string $cle, ?int $maintenant = null, ?string $dossier = null): array {
        $now = $maintenant ?? time();
        $dossier = $dossier ?? rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/jawla-admin';
        if ($cle === null || strlen($cle) < 32) return [503, null];                       // sans clé configurée : rien ne répond
        if (!self::https($serveur) && !conf('jawla_admin_http')) return [403, null];       // HTTPS seulement
        if (!self::dossier($dossier)) return [503, null];
        if (!self::cadence($dossier, $now)) { self::journal($dossier, $now, $chemin, 429); return [429, null]; }
        $route = preg_match('#/jawla-admin/v1/(clients|ping|evaluation|licence|sauvegardes|sauvegarde|restauration)(?:/(S\d{14}[a-f0-9]{8})/fichier)?/?$#', $chemin, $m) ? $m[1] : ''; $idSauv = (string)($m[2] ?? '');
        if ($route === 'sauvegardes' && $idSauv !== '') $route = 'fichier'; elseif ($route !== 'sauvegardes' && $idSauv !== '') $route = '';
        $t = (int)($serveur['HTTP_X_JD_TIME'] ?? 0); $n = (string)($serveur['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($serveur['HTTP_X_JD_SIG'] ?? '');
        if ($route === '' || abs($now - $t) > self::TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || $s === '') { self::journal($dossier, $now, $route ?: '?', 401); return [401, null]; }
        $attendu = hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $corps), $cle);
        if (!hash_equals($attendu, strtolower($s))) { self::journal($dossier, $now, $route, 401); return [401, null]; }
        if (!self::nonceNeuf($dossier, $n, $now)) { self::journal($dossier, $now, $route, 401); return [401, null]; }   // rejeu
        $action = in_array($route, ['evaluation', 'licence', 'sauvegarde', 'restauration'], true);
        if ($methode !== ($action ? 'POST' : 'GET')) { self::journal($dossier, $now, $route, 405); return [405, null]; }
        if ($action) return self::executer($route, $corps, (string)($serveur['HTTP_X_JD_IDEM'] ?? ''), $now, $dossier);
        try {
            if ($route === 'fichier') { $reponse = ['ok' => true] + Sauvegardes::lienFichier($idSauv, $now); }
            else $reponse = $route === 'ping' ? self::ping() : ($route === 'sauvegardes' ? self::listeSauvegardes($now) : self::clients($now));
        }
        catch (SijilError $e) { self::journal($dossier, $now, $route, $e->errCode === 'INTROUVABLE' ? 404 : 400); return self::refus($e->errCode === 'INTROUVABLE' ? 404 : 400, strtolower($e->errCode)); }
        catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); self::journal($dossier, $now, $route, 500); return [500, null]; }
        self::journal($dossier, $now, $route, 200);
        return [200, json_encode($reponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }
    public static function cle(): ?string {
        $k = getenv('JAWLA_ADMIN_KEY'); if ($k === false || $k === '') $k = $_SERVER['JAWLA_ADMIN_KEY'] ?? $_SERVER['REDIRECT_JAWLA_ADMIN_KEY'] ?? '';
        if ($k === '') $k = (string)conf('jawla_admin_key', '');
        return $k === '' ? null : (string)$k;
    }
    private static function https(array $s): bool { return (!empty($s['HTTPS']) && $s['HTTPS'] !== 'off') || strtolower((string)($s['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' || (string)($s['SERVER_PORT'] ?? '') === '443'; }
    private static function dossier(string $d): bool { foreach ([$d, $d . '/n', $d . '/idem'] as $x) if (!is_dir($x) && !@mkdir($x, 0750, true) && !is_dir($x)) return false; return true; }
    /** 30 appels par minute au plus, tous appels confondus (compteur dans un fichier). */
    private static function cadence(string $d, int $now): bool {
        $f = $d . '/cadence'; $h = @fopen($f, 'c+'); if (!$h) return false; flock($h, LOCK_EX);
        $v = explode(' ', trim((string)stream_get_contents($h))); $min = intdiv($now, 60); $nb = ((int)($v[0] ?? 0) === $min) ? (int)($v[1] ?? 0) : 0; $nb++;
        ftruncate($h, 0); rewind($h); fwrite($h, $min . ' ' . $nb); flock($h, LOCK_UN); fclose($h);
        return $nb <= self::LIMITE_MINUTE;
    }
    /** Jeton à usage unique : refusé s'il a déjà été vu dans les 5 dernières minutes. */
    private static function nonceNeuf(string $d, string $n, int $now): bool {
        foreach (glob($d . '/n/*') ?: [] as $f) if ($now - (int)@filemtime($f) > self::NONCE_TTL) @unlink($f);
        $f = $d . '/n/' . $n; $h = @fopen($f, 'x'); if (!$h) return false; fclose($h); @touch($f, $now); return true;
    }
    private static function ecrireJournal(string $d, string $fichier, string $ligne): void { $f = $d . '/' . $fichier; if (@filesize($f) > 1048576) @rename($f, $f . '.1'); @file_put_contents($f, $ligne . "\n", FILE_APPEND | LOCK_EX); }
    private static function journal(string $d, int $now, string $route, int $code): void { self::ecrireJournal($d, 'appels.log', gmdate('Y-m-d\TH:i:s\Z', $now) . ' ' . $route . ' ' . $code); }   // date, route et résultat : jamais la clé
    private static function ping(): array { return ['api' => 1, 'app' => 'sijil', 'version' => CFG()['VERSION']]; }

    // ----- liste des clients (lecture seule) -----
    private static function jour($v): ?string { $v = (string)$v; return preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null; }
    /** Statut réellement appliqué par Tenants (suspendu, fin de licence + 30 jours de consultation seule, blocage). */
    public static function statut(array $c, string $aujourdhui): string {
        if ($c['statut'] === 'suspendu') return 'suspendu';
        $fin = self::jour($c['fin_licence'] ?? '');
        if ($fin !== null) { $reste = Dates::diffDays($aujourdhui, $fin); if ($reste < -Tenants::GRACE_JOURS) return 'expire'; if ($reste < 0) return 'lecture_seule'; }
        return $c['statut'] === 'essai' ? 'essai' : 'actif';
    }
    /** Annuaire des clients de l'application : ni l'espace de l'éditeur (ancien super admin), ni la démonstration publique. */
    private static function annuaire(): array { return array_values(array_filter(Store::withPrefixe('', fn() => Store::readTable('Clients')), fn($c) => $c['classeur_id'] !== '' && $c['code'] !== 'DEMO')); }
    private static function jd(): array { return Store::withPrefixe('', fn() => Props::prefix('JD_')); }   // type, début et limite de licence mémorisés par les actions
    private static function vue(array $c, array $jd, string $aujourdhui): array {
        $nb = null; $derniere = null; $facturation = null; $admin = '';
        try {
            [$nb, $derniere, $facturation, $admin] = Tenants::dans($c['code'], function () {
                $users = array_filter(Agents::list(), fn($a) => $a['actif'] === '1' && ($a['type'] ?? '') !== 'vehicule');
                $der = ''; foreach ($users as $a) { $v = json_decode(Props::get('LC_MAIN_' . $a['id']) ?? '{}', true) ?: []; if (($v['last'] ?? '') > $der) $der = (string)$v['last']; }
                $adm = ''; foreach ($users as $a) if ($a['role'] === 'admin' && $adm === '') $adm = (string)$a['email'];
                return [count($users), $der, (Params::get()['facturation'] ?? '1') !== '0', $adm];
            });
        } catch (Throwable $e) { $nb = null; $derniere = null; $facturation = null; }
        $mail = self::mailDe($c); if ($mail === null && Format::validEmail((string)$admin)) $mail = (string)$admin;
        $modules = ['pointage', 'demandes', 'documents']; if ($facturation !== false) $modules[] = 'facturation';
        $type = $jd['JD_TYPE_' . $c['code']] ?? ($c['statut'] === 'essai' ? 'essai' : 'autre'); $lim = $jd['JD_LIMITE_' . $c['code']] ?? '';
        return ['id' => $c['code'], 'nom' => $c['nom'], 'contact_email' => $mail,
            'licence' => ['type' => $type, 'debut' => self::jour($jd['JD_DEBUT_' . $c['code']] ?? ''), 'fin' => self::jour($c['fin_licence'] ?? ''), 'statut' => self::statut($c, $aujourdhui)],
            'utilisateurs' => $nb, 'limite_utilisateurs' => ctype_digit((string)$lim) && $lim !== '' ? (int)$lim : null, 'modules' => $facturation === null ? [] : $modules, 'cree' => self::jour($c['cree_le'] ?? ''),
            'derniere_connexion' => ($derniere ?? '') !== '' && strtotime($derniere) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($derniere)) : null];
    }
    public static function clients(int $now): array {
        $aujourdhui = date('Y-m-d', $now); $jd = self::jd(); $out = [];
        foreach (self::annuaire() as $c) { if (count($out) >= self::MAX_CLIENTS) break; $out[] = self::vue($c, $jd, $aujourdhui); }
        $r = ['api' => 1, 'app' => 'sijil', 'version' => CFG()['VERSION'], 'generated' => gmdate('Y-m-d\TH:i:s\Z', $now), 'clients' => $out];
        if (SoloAcces::actif()) $r['solo'] = SoloEspace::compteurs(); // Sijil Solo : des chiffres seulement, jamais un compte ni une adresse
        return $r;
    }
    private static function mailDe(array $c): ?string { $m = trim((string)($c['contact'] ?? '')); return $m !== '' && Format::validEmail($m) && strlen($m) <= 120 ? strtolower($m) : null; }

    // ----- actions (v2) : un seul client, aucune suppression -----
    private static function refus(int $code, string $err): array { return [$code, json_encode(['ok' => false, 'err' => $err])]; }
    /** Une action déjà vue (même X-JD-Idem) renvoie le résultat déjà obtenu sans rien refaire ; seul un succès est mémorisé. */
    private static function executer(string $route, string $corps, string $idem, int $now, string $dossier): array {
        if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) { self::journal($dossier, $now, $route, 400); return self::refus(400, 'idem'); }
        foreach (glob($dossier . '/idem/*') ?: [] as $f) if ($now - (int)@filemtime($f) > self::IDEM_JOURS * 86400) @unlink($f);
        $h = @fopen($dossier . '/idem/' . $idem, 'c+'); if (!$h) return [503, null]; flock($h, LOCK_EX);
        try {
            $deja = (string)stream_get_contents($h);
            if ($deja !== '') { $r = json_decode($deja, true); self::journal($dossier, $now, $route . ' idem', (int)$r['code']); return [(int)$r['code'], (string)$r['corps']]; }
            $b = json_decode($corps, true);
            if (!is_array($b)) { self::journal($dossier, $now, $route, 400); return self::refus(400, 'corps'); }
            try { [$code, $rep, $client, $action] = $route === 'evaluation' ? self::evaluation($b, $now) : ($route === 'licence' ? self::licence($b, $now) : ($route === 'sauvegarde' ? self::sauvegarde($b, $now) : self::restauration($b, $now))); }
            catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); self::journal($dossier, $now, $route, 500); return self::refus(500, 'erreur'); }
            self::journal($dossier, $now, $route, $code);
            if ($code !== 200) return [$code, json_encode($rep)];
            $json = json_encode($rep, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            ftruncate($h, 0); rewind($h); fwrite($h, json_encode(['code' => 200, 'corps' => $json]));
            self::ecrireJournal($dossier, 'actions.log', gmdate('Y-m-d\TH:i:s\Z', $now) . ' ' . $action . ' ' . $client . ' ' . $idem);   // date, action, client, idem
            return [200, $json];
        } finally { flock($h, LOCK_UN); fclose($h); }
    }
    private static function majAnnuaire(string $code, array $patch): array {
        $res = Store::withPrefixe('', function () use ($code, $patch) {
            $rows = Store::readTable('Clients'); $res = null;
            foreach ($rows as $i => $r) if ($r['code'] === $code) { foreach ($patch as $k => $v) $rows[$i][$k] = $v; $res = $rows[$i]; }
            Store::writeTable('Clients', array_values($rows)); return $res;
        });
        Tenants::recharger();   // l'annuaire mémorisé par Tenants est relu (même requête)
        return $res;
    }
    private static function memo(string $cle, string $valeur): void { Store::withPrefixe('', fn() => Props::set($cle, $valeur)); }
    private static function dateValide($d): bool { return is_string($d) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) && (int)$m[1] >= 2000 && (int)$m[1] <= 2100; }
    private static function entier($v, int $min, int $max): ?int { if (is_int($v)) $n = $v; elseif (is_string($v) && ctype_digit($v)) $n = (int)$v; else return null; return $n >= $min && $n <= $max ? $n : null; }
    private static function codeDe(string $nom): string {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom); $slug = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $t !== false ? $t : $nom)), 0, 12);
        if (strlen($slug) < 2) $slug = 'ESSAI';
        $pris = array_column(Store::withPrefixe('', fn() => Store::readTable('Clients')), 'code'); $code = $slug;
        for ($i = 0; in_array($code, $pris, true) || in_array($code, ['ADMIN', 'DEMO', 'PRINCIPAL'], true); $i++) $code = $slug . '-' . random_int(10, 99 + $i * 100);
        return substr($code, 0, 20);
    }
    /** @return array{0:int,1:array,2:string,3:string} code HTTP, réponse, client concerné, action */
    // ----- sauvegardes (règle commune : docs/SAUVEGARDES-MULTISITES.md de la console) -----
    private static function listeSauvegardes(int $now): array {
        return ['api' => 1, 'app' => 'sijil', 'version' => CFG()['VERSION'], 'sauvegardes' => Sauvegardes::lister(), 'derniere_ok' => Sauvegardes::derniereOk(), 'prochaine' => Sauvegardes::prochaine($now)];
    }
    /** POST /sauvegarde {espace|"tous", type?} : lance une sauvegarde (« auto » par défaut, « manuelle » depuis le bouton de la console). */
    private static function sauvegarde(array $b, int $now): array {
        $esp = trim((string)($b['espace'] ?? '')); $type = (string)($b['type'] ?? 'auto');
        if ($esp === '' || !in_array($type, ['auto', 'manuelle'], true)) return [400, ['ok' => false, 'err' => 'corps'], $esp ?: '-', 'sauvegarde'];
        $cibles = strtolower($esp) === 'tous' ? array_keys(Sauvegardes::espaces()) : [strtoupper($esp)];
        if (strtolower($esp) !== 'tous' && !isset(Sauvegardes::espaces()[$cibles[0]])) return [404, ['ok' => false, 'err' => 'espace'], $esp, 'sauvegarde'];
        $faites = []; $echecs = [];
        foreach ($cibles as $c) { try { $faites[] = Sauvegardes::creer($c, $type, 'console'); } catch (Throwable $e) { error_log('jawla-admin sauvegarde ' . $c . ' : ' . $e->getMessage()); $echecs[] = ['espace' => $c, 'err' => 'echec']; } }
        if (!$faites) return [500, ['ok' => false, 'err' => 'echec', 'echecs' => $echecs], $esp, 'sauvegarde'];
        return [200, ['ok' => true, 'sauvegardes' => $faites, 'echecs' => $echecs], strtolower($esp) === 'tous' ? 'tous' : $cibles[0], 'sauvegarde'];
    }
    /** POST /restauration {id, espace, confirme} : un seul espace ; refus si le fichier n'appartient pas à l'espace cible. */
    private static function restauration(array $b, int $now): array {
        $id = (string)($b['id'] ?? ''); $esp = strtoupper(trim((string)($b['espace'] ?? ''))); $conf = (string)($b['confirme'] ?? '');
        if ($id === '' || $esp === '' || $esp === 'TOUS' || $conf === '') return [400, ['ok' => false, 'err' => 'corps'], $esp ?: '-', 'restauration'];
        try { $r = Sauvegardes::restaurer($id, $esp, $conf, 'console'); }
        catch (SijilError $e) {
            $http = ['INTROUVABLE' => 404, 'ESPACE' => 409, 'ALTEREE' => 409, 'CONFIRMATION' => 400, 'SCHEMA' => 422][$e->errCode] ?? 400;
            return [$http, ['ok' => false, 'err' => strtolower($e->errCode)], $esp, 'restauration'];
        }
        return [200, ['ok' => true, 'restauration' => ['espace' => $esp, 'id' => $id, 'avant' => $r['avant'], 'tables' => $r['tables'], 'pointage' => $r['pointage']]], $esp, 'restauration'];
    }
    private static function evaluation(array $b, int $now): array {
        $nom = trim((string)($b['nom'] ?? '')); $mail = strtolower(trim((string)($b['contact_email'] ?? ''))); $jours = self::entier($b['jours'] ?? null, 1, 60);
        if ($nom === '' || mb_strlen($nom) > 120 || !filter_var($mail, FILTER_VALIDATE_EMAIL) || !Format::validEmail($mail) || strlen($mail) > 120 || $jours === null) return [422, ['ok' => false, 'err' => 'valeurs'], '-', 'evaluation'];
        $code = self::codeDe($nom); $fin = date('Y-m-d', $now + $jours * 86400); $aujourdhui = date('Y-m-d', $now);
        // Le mot de passe de l'administrateur est tiré au hasard et n'est jamais communiqué : le gérant choisit le sien par le lien d'invitation.
        Tenants::creer(['code' => $code, 'nom' => $nom, 'admin_email' => $mail, 'admin_password' => bin2hex(random_bytes(16)), 'statut' => 'essai', 'fin_licence' => $fin, 'contact' => $mail, 'admin_nom' => 'Gestionnaire ' . $nom]);
        self::memo('JD_TYPE_' . $code, 'essai'); self::memo('JD_DEBUT_' . $code, $aujourdhui);
        $lien = Tenants::lien($code) . '&mdp=1'; $envoye = true;
        try {
            Mail::send(['to' => $mail, 'replyTo' => Tenants::contact()['email'] ?: null, 'subject' => 'Votre évaluation de Sijil — ' . mb_substr($nom, 0, 80), 'societe' => $nom, 'cta' => ['label' => 'Choisir mon mot de passe', 'url' => $lien],
                'body' => "Bonjour,\n\nVotre espace d'évaluation Sijil « $nom » est prêt, pour $jours jours (jusqu'au " . implode('/', array_reverse(explode('-', $fin))) . ").\n\nPour choisir votre mot de passe, ouvrez ce lien :\n$lien\n\nVotre identifiant : $mail\nCode entreprise : $code\n\nSur la page qui s'ouvre, saisissez votre adresse e-mail : un code à 6 chiffres vous est envoyé pour choisir votre mot de passe.\n\nCordialement,\nJawlaDev"]);
        } catch (Throwable $e) { error_log('jawla-admin : invitation non envoyée (' . $e->getMessage() . ')'); $envoye = false; }
        $c = Tenants::find($code); $vue = self::vue($c, self::jd(), $aujourdhui);
        return [200, ['ok' => true, 'client' => $vue, 'invitation' => $envoye ? 'envoyee' : 'non_envoyee'], $code, 'evaluation'];
    }
    private static function licence(array $b, int $now): array {
        $aujourdhui = date('Y-m-d', $now); $id = Tenants::norm((string)($b['id'] ?? '')); $act = (string)($b['action'] ?? '');
        if ($id === '' || $act === '') return [400, ['ok' => false, 'err' => 'corps'], $id ?: '-', $act ?: '-'];
        $c = null; foreach (self::annuaire() as $x) if ($x['code'] === $id) $c = $x;
        if (!$c) return [404, ['ok' => false, 'err' => 'client'], $id, $act];
        $jd = self::jd(); $err = null; $patch = [];
        if ($act === 'prolonger') {
            $n = self::entier($b['jours'] ?? null, 1, 3650); $fin = self::jour($c['fin_licence'] ?? '');
            if ($n === null) $err = [422, 'valeurs']; elseif ($fin === null) $err = [409, 'illimitee'];
            else $patch = ['fin_licence' => date('Y-m-d', strtotime(max($fin, $aujourdhui) . ' +' . $n . ' days'))];
        } elseif ($act === 'fin') {
            if (!self::dateValide($b['date'] ?? null)) $err = [422, 'valeurs']; else $patch = ['fin_licence' => (string)$b['date']];
        } elseif ($act === 'suspendre') {
            if ($c['statut'] === 'suspendu') $err = [409, 'deja_suspendu']; else { self::memo('JD_AVANT_' . $id, $c['statut']); $patch = ['statut' => 'suspendu']; }
        } elseif ($act === 'reactiver') {
            if ($c['statut'] !== 'suspendu') $err = [409, 'non_suspendu']; else { $av = $jd['JD_AVANT_' . $id] ?? 'actif'; $patch = ['statut' => in_array($av, ['essai', 'actif'], true) ? $av : 'actif']; }
        } elseif ($act === 'convertir') {
            $type = (string)($b['type'] ?? ''); $lim = $b['limite_utilisateurs'] ?? null; $limOk = $lim === null || $lim === '' || self::entier($lim, 1, 100000) !== null;
            if (!in_array($type, ['mensuel', 'annuel'], true) || !self::dateValide($b['fin'] ?? null) || (string)$b['fin'] < $aujourdhui || !$limOk) $err = [422, 'valeurs'];
            elseif ($c['statut'] !== 'essai') $err = [409, 'deja_payant'];
            else { $patch = ['statut' => 'actif', 'fin_licence' => (string)$b['fin']]; self::memo('JD_TYPE_' . $id, $type); self::memo('JD_DEBUT_' . $id, $aujourdhui); if ($lim !== null && $lim !== '') self::memo('JD_LIMITE_' . $id, (string)self::entier($lim, 1, 100000)); }
        } else $err = [422, 'action'];
        if ($err) return [$err[0], ['ok' => false, 'err' => $err[1]], $id, $act];
        $c2 = self::majAnnuaire($id, $patch);
        return [200, ['ok' => true, 'client' => self::vue($c2, self::jd(), $aujourdhui)], $id, $act];
    }
}
