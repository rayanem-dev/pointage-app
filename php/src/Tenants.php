<?php
/**
 * Plusieurs sociétés dans la MÊME base MySQL. Miroir de appscript/Tenants.gs.
 *  - L'annuaire est la table commune « clients » (code, nom, statut, fin de licence…) ; la colonne classeur_id y contient le préfixe des tables de la société (« c_acme_ »).
 *  - Chaque société a son propre jeu de tables (c_acme_agents, c_acme_pointage…) et son dossier de fichiers : aucune donnée n'est partagée.
 *  - L'espace principal (l'éditeur, code réservé ADMIN) garde les tables sans préfixe : une installation existante devient l'espace principal sans rien migrer.
 *  - Sans aucune société dans l'annuaire, tout fonctionne comme avant (une seule société, pas de code).
 */
final class Tenants {
    const STATUTS = ['essai', 'actif', 'suspendu']; const GRACE_JOURS = 30; const AVERTIR_JOURS = 15;
    private static string $code = ''; private static ?array $licence = null; private static ?array $annuaire = null;

    public static function norm($c): string { return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$c)); }
    private static function validCode(string $c): bool { return (bool)preg_match('/^[A-Z0-9][A-Z0-9_-]{1,19}$/', $c) && $c !== 'ADMIN'; }
    private static function prefixeDe(string $code): string { return 'c_' . strtolower($code) . '_'; }
    private static function liste(): array { if (self::$annuaire === null) { try { self::$annuaire = Store::withPrefixe('', fn() => Store::readTable('Clients')); } catch (Throwable $e) { self::$annuaire = []; } } return self::$annuaire; }
    private static function oublier(): void { self::$annuaire = null; }
    /** Relit l'annuaire (après une écriture faite hors de cette classe, par l'API d'administration JawlaDev). */
    public static function recharger(): void { self::$annuaire = null; }
    private static function sauver(array $rows): void { Store::withPrefixe('', fn() => Store::writeTable('Clients', array_values($rows))); self::oublier(); }
    private static function trouver(string $code): ?array { foreach (self::liste() as $c) if ($c['code'] === $code) return $c; return null; }
    public static function multi(): bool { return count(self::liste()) > 0; }
    private static function simplifier(string $t): string {
        $t = mb_strtolower(Format::stripAccents($t));
        $t = preg_replace('/\b(sarl|sarlu|eurl|spa|sas|snc|scs|ste|societe|entreprise|ets|etablissements?|groupe)\b/u', ' ', $t);
        return preg_replace('/[^a-z0-9]/', '', $t);
    }
    /** Détection du code d'après ce que l'utilisateur tape (code ou nom, « SARL » et accents ignorés) : au moins 3 caractères, et seulement si UNE seule entreprise correspond.
     *  Aucune liste n'est jamais renvoyée ; 60 appels par minute et par adresse. */
    public static function detecter($q): ?array {
        $dir = rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/detect'; @mkdir($dir, 0750, true);
        $f = $dir . '/' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local')) . '-' . gmdate('YmdHi'); $n = (int)@file_get_contents($f) + 1; @file_put_contents($f, (string)$n);
        foreach (glob($dir . '/*') ?: [] as $old) if (filemtime($old) < time() - 300) @unlink($old);
        if ($n > 60) throw httpErr('Trop de recherches, réessayez dans une minute');
        $qn = self::simplifier((string)$q); if (strlen($qn) < 3) return null;
        $trouves = [];
        foreach (self::liste() as $c) {
            if (in_array($c['code'], ['ADMIN', 'DEMO'], true) || ($c['statut'] ?? '') === 'suspendu') continue;
            if (strpos(self::simplifier($c['code']), $qn) === 0 || strpos(self::simplifier($c['nom']), $qn) === 0) $trouves[$c['code']] = $c;
        }
        foreach ($trouves as $c) if (self::simplifier($c['code']) === $qn) return ['code' => $c['code'], 'nom' => $c['nom']]; // code exact : prioritaire
        if (count($trouves) !== 1) return null;
        $c = reset($trouves); return ['code' => $c['code'], 'nom' => $c['nom']];
    }
    /** Société de l'annuaire d'après son code, ou null. */
    public static function find($code): ?array { return self::trouver(self::norm($code)); }
    /** Exécute fn dans l'espace d'une société (ses tables, son code), puis revient à l'espace courant. */
    public static function dans($code, callable $fn) { $c = self::trouver(self::norm($code)); if (!$c) throw httpErr('Société introuvable'); return self::chez($c, $fn); }
    public static function codeActuel(): string { if (self::$code !== '' && self::$code !== 'ADMIN') return self::$code; foreach (self::liste() as $r) if ($r['classeur_id'] === '') return $r['code']; return ''; }
    public static function code(): string { return self::$code; }
    /** Espace principal sans code (session ouverte avant l'annuaire). */
    public static function useSans(): void { self::$code = ''; self::$licence = null; Store::setPrefix(''); }

    // ----- licence : à la date de fin, consultation seule 30 jours, puis blocage -----
    public static function licenceInfo(?array $c): ?array {
        if (!$c || ($c['fin_licence'] ?? '') === '') return null;
        $restant = Dates::diffDays(Dates::today(), $c['fin_licence']);
        return ['fin' => $c['fin_licence'], 'restant' => $restant, 'lecture_seule' => $restant < 0, 'blocage_dans' => $restant < 0 ? self::GRACE_JOURS + $restant : null, 'avertir' => $restant >= 0 && $restant <= self::AVERTIR_JOURS];
    }
    private static function verifierLicence(array $c): void {
        self::$licence = null;
        if ($c['statut'] === 'suspendu') throw httpErr("Accès suspendu : contactez l'éditeur ou votre administrateur", 'SUSPENDU');
        $l = self::licenceInfo($c); if (!$l) return;
        if ($l['restant'] < -self::GRACE_JOURS) throw httpErr('Licence expirée le ' . implode('/', array_reverse(explode('-', $c['fin_licence']))) . " : accès bloqué, contactez l'éditeur", 'SUSPENDU');
        self::$licence = $l;
    }
    public static function licence(): ?array { return self::$licence; }
    public static function lectureSeule(): bool { return self::$licence !== null && self::$licence['lecture_seule']; }

    private static function echecCode(): void {
        $n = (int)(Cache::get('CODE_FAILS') ?? 0); if ($n >= 60) throw httpErr('Trop de codes incorrects, réessayez dans 10 minutes');
        Cache::put('CODE_FAILS', (string)($n + 1), 600); throw httpErr('Code entreprise inconnu');
    }
    /** Positionne la société courante. Sans annuaire : installation à société unique (aucun code). */
    public static function use($code = ''): array {
        $code = self::norm($code); self::$licence = null; Store::setPrefix('');
        if ($code === 'ADMIN') { self::$code = 'ADMIN'; return ['code' => 'ADMIN', 'nom' => 'Administration', 'master' => true]; }
        if (!self::multi()) { self::$code = ''; return ['code' => '', 'nom' => '', 'master' => true]; }
        if ($code === '') throw httpErr('Code entreprise requis');
        $c = self::trouver($code); if (!$c) self::echecCode();
        self::verifierLicence($c);
        self::$code = $c['code']; Store::setPrefix($c['classeur_id']);
        return $c;
    }
    private static function chez(array $c, callable $fn) {
        $gardeCode = self::$code; $gardePrefixe = Store::prefix(); $gardeLic = self::$licence;
        try { Store::setPrefix($c['classeur_id']); self::$code = $c['classeur_id'] === '' ? '' : $c['code']; return $fn(); }
        finally { Store::setPrefix($gardePrefixe); self::$code = $gardeCode; self::$licence = $gardeLic; }
    }

    // ----- éditeur -----
    private static function emailsEditeur(): array { return array_values(array_filter(preg_split('/[\s,;]+/', strtolower((string)conf('owner_emails', ''))))); }
    public static function isOwner(?array $u): bool {
        if (!$u || $u['role'] !== 'admin' || Store::prefix() !== '') return false;
        $o = self::emailsEditeur(); return !$o || in_array(strtolower($u['email']), $o, true);
    }
    public static function requireOwner(?array $u): void { if (!self::isOwner($u)) throw httpErr("Réservé à l'éditeur", 'FORBIDDEN'); }
    public static function lien(string $code = ''): string { return Mail::shell() . ($code !== '' ? '?c=' . $code : ''); }
    private static function vue(array $c): array {
        return ['code' => $c['code'], 'nom' => $c['nom'], 'statut' => $c['statut'], 'fin_licence' => $c['fin_licence'], 'contact' => $c['contact'], 'exec_url' => '', 'note' => $c['note'], 'cree_le' => $c['cree_le'],
            'principal' => $c['classeur_id'] === '', 'vitrine' => $c['vitrine'] === '1', 'lien' => self::lien($c['code']), 'classeur' => ''];
    }
    private static function introuvable(string $code): array { $c = self::trouver(self::norm($code)); if (!$c) throw httpErr('Client introuvable'); return $c; }
    public static function clients(array $u): array {
        self::requireOwner($u);
        return ['clients' => array_values(array_map([self::class, 'vue'], array_filter(self::liste(), fn($c) => $c['classeur_id'] !== ''))), 'base' => Mail::shell()];
    }
    /** L'espace principal devient une ligne de l'annuaire dès la création de la première société. */
    private static function ligneEspacePrincipal(array $rows): array {
        foreach ($rows as $r) if ($r['classeur_id'] === '') return $rows;
        $p = Params::get(); $code = substr(self::norm($p['prestataire_nom'] ?? ''), 0, 14);
        if (!self::validCode($code) || in_array($code, array_column($rows, 'code'), true)) $code = 'PRINCIPAL';
        array_unshift($rows, ['code' => $code, 'nom' => ($p['prestataire_nom'] ?? '') ?: 'Espace principal', 'classeur_id' => '', 'statut' => 'actif', 'fin_licence' => '', 'contact' => '', 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => 'Espace principal (éditeur)', 'vitrine' => '0']);
        return $rows;
    }
    // ----- récupération de l'annuaire (après une restauration qui l'aurait écrasé) -----
    private static function sauvegardesAvecAnnuaire(): array {
        $d = rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/backups'; $out = [];
        foreach (glob($d . '/B*.json') ?: [] as $f) {
            $j = json_decode((string)file_get_contents($f), true); $rows = $j['dump']['tables']['Clients'] ?? [];
            if (!is_array($rows) || !$rows) continue;
            $out[] = ['id' => basename($f, '.json'), 'nom' => (string)($j['nom'] ?? ''), 'date' => (string)($j['date'] ?? ''), 'entreprises' => array_values(array_map(fn($r) => (string)($r['nom'] ?? '') . ' (' . ($r['code'] ?? '') . ')', array_filter($rows, fn($r) => ($r['classeur_id'] ?? '') !== ''))), 'rows' => $rows];
        }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }
    /** Entreprises dont les tables existent dans la base mais qui ne sont plus dans l'annuaire. */
    private static function entreprisesOrphelines(): array {
        $connus = []; foreach (self::liste() as $c) if ($c['classeur_id'] !== '') $connus[$c['classeur_id']] = true;
        $out = [];
        foreach (Store::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if (!preg_match('/^(c_[a-z0-9_-]{2,20}_)agents$/', $t, $m) || isset($connus[$m[1]])) continue;
            $nom = ''; try { $nom = Store::withPrefixe($m[1], fn() => (string)(Params::get()['prestataire_nom'] ?? '')); } catch (Throwable $e) { /* tables incomplètes */ }
            $code = strtoupper(trim($m[1], '_')); $code = substr($code, 2); // « c_acme_ » -> ACME
            $out[] = ['code' => $code, 'nom' => $nom ?: $code, 'classeur_id' => $m[1]];
        }
        return $out;
    }
    public static function recuperation(array $u): array {
        self::requireOwner($u);
        return ['sauvegardes' => array_map(fn($b) => array_diff_key($b, ['rows' => 1]), self::sauvegardesAvecAnnuaire()), 'orphelines' => self::entreprisesOrphelines(), 'dans_annuaire' => count(array_filter(self::liste(), fn($c) => $c['classeur_id'] !== ''))];
    }
    /** Remet dans l'annuaire les entreprises absentes (depuis une sauvegarde, ou d'après les tables retrouvées dans la base). N'efface et ne modifie jamais une ligne existante. */
    public static function recuperer(array $u, ?array $o): array {
        self::requireOwner($u); $o = $o ?? []; $rows = self::liste(); $codes = array_column($rows, 'code'); $ajoutes = [];
        if (($o['source'] ?? '') === 'sauvegarde') {
            $b = null; foreach (self::sauvegardesAvecAnnuaire() as $x) if ($x['id'] === ($o['id'] ?? '')) $b = $x;
            if (!$b) throw httpErr('Sauvegarde introuvable');
            foreach ($b['rows'] as $r) { $r = array_merge(['code' => '', 'nom' => '', 'classeur_id' => '', 'statut' => 'actif', 'fin_licence' => '', 'contact' => '', 'exec_url' => '', 'cree_le' => '', 'note' => '', 'vitrine' => '0'], array_intersect_key($r, ['code' => 1, 'nom' => 1, 'classeur_id' => 1, 'statut' => 1, 'fin_licence' => 1, 'contact' => 1, 'exec_url' => 1, 'cree_le' => 1, 'note' => 1, 'vitrine' => 1])); if ($r['code'] === '' || in_array($r['code'], $codes, true)) continue; $rows[] = $r; $codes[] = $r['code']; $ajoutes[] = $r['nom']; }
        } elseif (($o['source'] ?? '') === 'base') {
            foreach (self::entreprisesOrphelines() as $e) { if (in_array($e['code'], $codes, true)) continue; $rows[] = ['code' => $e['code'], 'nom' => $e['nom'], 'classeur_id' => $e['classeur_id'], 'statut' => 'actif', 'fin_licence' => '', 'contact' => '', 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => 'Retrouvée dans la base (licence à vérifier)', 'vitrine' => '0']; $codes[] = $e['code']; $ajoutes[] = $e['nom']; }
        } else throw httpErr('Source inconnue');
        if (!$ajoutes) return ['ajoutes' => []];
        $rows = self::ligneEspacePrincipal($rows); self::sauver($rows);
        return ['ajoutes' => $ajoutes];
    }
    public static function create(array $u, ?array $o): array { self::requireOwner($u); return self::creer($o); }
    /** Création d'une société sans contrôle de droits : réservée à des appelants déjà authentifiés (console de l'éditeur ci-dessus, API d'administration JawlaDev signée). */
    public static function creer(?array $o): array {
        $o = $o ?? [];
        $code = self::norm($o['code'] ?? ''); $nom = trim((string)($o['nom'] ?? '')); $email = strtolower(trim((string)($o['admin_email'] ?? '')));
        if (!self::validCode($code)) throw httpErr('Code : 2 à 20 caractères (lettres, chiffres, - ou _)');
        if ($nom === '') throw httpErr('Nom de la société obligatoire');
        if (!Format::validEmail($email)) throw httpErr("E-mail de l'administrateur invalide");
        if (!empty($o['fin_licence']) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$o['fin_licence'])) throw httpErr('Fin de licence : AAAA-MM-JJ');
        $rows = self::ligneEspacePrincipal(self::liste());
        foreach ($rows as $r) if ($r['code'] === $code) throw httpErr('Ce code existe déjà');
        $prefixe = self::prefixeDe($code); $password = (string)($o['admin_password'] ?? '') ?: substr(bin2hex(random_bytes(8)), 0, 10);
        $row = ['code' => $code, 'nom' => $nom, 'classeur_id' => $prefixe, 'statut' => ($o['statut'] ?? '') === 'essai' ? 'essai' : 'actif', 'fin_licence' => (string)($o['fin_licence'] ?? ''), 'contact' => trim((string)($o['contact'] ?? '')), 'exec_url' => '', 'cree_le' => Dates::today(), 'note' => '', 'vitrine' => '0'];
        // DDL hors transaction (MySQL valide implicitement) : les tables de la société sont créées d'abord, puis l'annuaire est mis à jour
        $garde = Store::prefix();
        try {
            Store::setPrefix($prefixe); Setup::createTables(); Store::reset();
            Agents::ensureAdmin($email, $password, trim((string)($o['admin_nom'] ?? '')) ?: 'Gestionnaire ' . $nom);
            Params::set(['prestataire_nom' => $nom]); Store::reset();
        } finally { Store::setPrefix($garde); }
        $rows[] = $row; self::sauver($rows);
        $url = self::lien($code);
        return ['client' => self::vue($row), 'admin' => ['email' => $email, 'password' => $password],
            'message' => "Bonjour,\nVotre espace Sijil « $nom » est prêt.\nLien : $url\nCode entreprise : $code\nIdentifiant : $email\nMot de passe provisoire : $password\n(à changer à la première connexion)\n\nCordialement."];
    }
    public static function update(array $u, $code, ?array $patch): array {
        self::requireOwner($u); $patch = $patch ?? []; $rows = self::liste(); $i = null;
        foreach ($rows as $k => $r) if ($r['code'] === self::norm($code)) $i = $k;
        if ($i === null) throw httpErr('Client introuvable');
        $c = &$rows[$i];
        if (isset($patch['statut'])) { if (!in_array($patch['statut'], self::STATUTS, true)) throw httpErr('Statut invalide'); if ($c['classeur_id'] === '' && $patch['statut'] === 'suspendu') throw httpErr("L'espace principal (annuaire, éditeur) ne peut pas être suspendu"); $c['statut'] = $patch['statut']; }
        if (isset($patch['fin_licence'])) { if ($patch['fin_licence'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$patch['fin_licence'])) throw httpErr('Fin de licence : AAAA-MM-JJ'); $c['fin_licence'] = (string)$patch['fin_licence']; }
        if (isset($patch['vitrine'])) $c['vitrine'] = in_array($patch['vitrine'], [true, '1', 1], true) ? '1' : '0';
        foreach (['nom', 'contact', 'note'] as $k) if (isset($patch[$k])) $c[$k] = trim((string)$patch[$k]);
        $copie = $c; unset($c); self::sauver($rows);
        return self::vue($copie);
    }
    public static function remove(array $u, $code, $confirm): array {
        self::requireOwner($u); $c = self::introuvable((string)$code);
        if ($c['classeur_id'] === '') throw httpErr("L'espace principal (annuaire, éditeur) ne peut pas être supprimé");
        if (self::norm($confirm) !== $c['code']) throw httpErr('Confirmation incorrecte : tapez le code du client (' . $c['code'] . ')');
        $pdo = Store::pdo();
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) if (strpos($t, $c['classeur_id']) === 0) $pdo->exec('DROP TABLE `' . $t . '`');
        self::supprimerDossier(rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/files/' . rtrim($c['classeur_id'], '_'));
        self::sauver(array_values(array_filter(self::liste(), fn($r) => $r['code'] !== $c['code'])));
        return ['supprime' => $c['code']];
    }
    private static function supprimerDossier(string $d): void { if (!is_dir($d)) return; foreach (scandir($d) ?: [] as $f) if ($f !== '.' && $f !== '..') { $p = $d . '/' . $f; is_dir($p) ? self::supprimerDossier($p) : @unlink($p); } @rmdir($d); }
    public static function admins(array $u, $code): array {
        self::requireOwner($u);
        return self::chez(self::introuvable((string)$code), fn() => array_values(array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'email' => $a['email'], 'actif' => $a['actif']], array_filter(Agents::list(), fn($a) => $a['role'] === 'admin'))));
    }
    public static function users(array $u, $code): array {
        self::requireOwner($u); $ordre = ['admin' => 1, 'chef' => 2, 'agent' => 3, 'client' => 4];
        return self::chez(self::introuvable((string)$code), function () use ($ordre) {
            $l = array_values(array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'role' => $a['role'], 'contrat' => $a['contrat'], 'email' => $a['email']], array_filter(Agents::list(), fn($a) => $a['actif'] === '1' && $a['type'] !== 'vehicule')));
            usort($l, fn($x, $y) => (($ordre[$x['role']] ?? 9) <=> ($ordre[$y['role']] ?? 9)) ?: strcasecmp($x['nom'], $y['nom'])); return $l;
        });
    }
    public static function adminUpdate(array $u, $code, ?array $o): array {
        self::requireOwner($u); $o = $o ?? [];
        return self::chez(self::introuvable((string)$code), function () use ($o) {
            $a = null; foreach (Agents::list() as $x) if ($x['role'] === 'admin' && $x['id'] === ($o['id'] ?? '')) $a = $x;
            if (!$a) throw httpErr('Administrateur introuvable');
            $pseudo = ['role' => 'admin', 'id' => '']; $data = [];
            if (isset($o['email']) && strtolower(trim((string)$o['email'])) !== $a['email']) $data['email'] = $o['email'];
            if (isset($o['nom']) && trim((string)$o['nom']) !== '' && trim((string)$o['nom']) !== $a['nom']) $data['nom'] = $o['nom'];
            if ($data) Agents::update($pseudo, $a['id'], $data);
            $password = '';
            if (!empty($o['reinit']) || (string)($o['password'] ?? '') !== '') { $password = (string)($o['password'] ?? '') ?: substr(bin2hex(random_bytes(8)), 0, 10); Agents::setPassword($pseudo, $a['id'], $password); }
            $b = Agents::get($a['id']); return ['id' => $b['id'], 'nom' => $b['nom'], 'email' => $b['email'], 'password' => $password];
        });
    }
    public static function adminSendAccess(array $u, $code, $id): array {
        self::requireOwner($u); $c = self::introuvable((string)$code);
        return self::chez($c, function () use ($u, $c, $id) {
            $a = null; foreach (Agents::list() as $x) if ($x['role'] === 'admin' && $x['id'] === $id) $a = $x;
            if (!$a) throw httpErr('Administrateur introuvable');
            if (!Format::validEmail($a['email'] ?? '')) throw httpErr("Ce gérant n'a pas d'adresse e-mail valide");
            $pw = substr(bin2hex(random_bytes(8)), 0, 10); Agents::setPassword(['role' => 'admin', 'id' => ''], $a['id'], $pw);
            $societe = Params::get()['prestataire_nom'] ?: $c['nom']; $lien = self::lien($c['code']);
            Mail::send(['to' => $a['email'], 'replyTo' => $u['email'] ?: null, 'subject' => 'Votre accès Sijil — ' . $societe, 'societe' => $societe, 'cta' => ['label' => 'Ouvrir Sijil', 'url' => $lien],
                'body' => 'Bonjour ' . $a['nom'] . ",\n\nVotre espace Sijil ($societe) est prêt :\nLien : $lien\nCode entreprise : " . $c['code'] . "\nIdentifiant : " . $a['email'] . "\nMot de passe provisoire : $pw\n(à changer à la première connexion)"]);
            return ['envoye' => true, 'to' => $a['email']];
        });
    }
    /** Accès direct à l'espace d'un client (support) : session de son administrateur, ou de l'utilisateur choisi, sans mot de passe. */
    public static function access(array $u, $code, $userId = ''): array {
        self::requireOwner($u); $c = self::introuvable((string)$code); self::verifierLicence($c); self::$licence = null;
        $cible = self::chez($c, function () use ($userId) {
            foreach (Agents::list() as $a) if ($a['actif'] === '1' && $a['type'] !== 'vehicule' && ($userId ? $a['id'] === $userId : $a['role'] === 'admin')) return $a; return null;
        });
        if (!$cible) throw httpErr($userId ? 'Utilisateur introuvable' : 'Aucun administrateur actif dans cet espace');
        return array_merge(['code' => $c['code'], 'societe' => $c['nom'], 'statut' => $c['statut']], Auth::openSession($c['code'], $cible));
    }
    public static function test(array $u, $code): array {
        self::requireOwner($u); $c = self::introuvable((string)$code);
        try { return self::chez($c, fn() => ['ok' => true, 'classeur' => $c['classeur_id'], 'onglets' => count(array_filter(Store::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), fn($t) => strpos($t, $c['classeur_id']) === 0)), 'agents' => count(array_filter(Agents::list(), fn($a) => $a['role'] !== 'admin' && $a['role'] !== 'client')), 'detail' => 'Tables de la société trouvées dans la base.']); }
        catch (Throwable $e) { return ['ok' => false, 'detail' => $e->getMessage()]; }
    }
    /** Activité de toutes les sociétés (éditeur) : qui est en ligne, dernières connexions. */
    public static function activityAll(array $u): array {
        self::requireOwner($u); $rows = self::liste(); $out = [];
        if (!$rows) $rows = [['code' => '', 'nom' => 'Espace principal', 'classeur_id' => '', 'statut' => 'actif', 'fin_licence' => '']];
        foreach ($rows as $c) {
            $item = ['code' => $c['classeur_id'] !== '' ? $c['code'] : '', 'nom' => $c['nom'] ?: $c['code'], 'statut' => $c['statut'] ?: 'actif', 'fin_licence' => $c['fin_licence'] ?? '', 'principal' => $c['classeur_id'] === '', 'gens' => [], 'erreur' => ''];
            try { $item['gens'] = self::chez($c, fn() => Auth::activity()); } catch (Throwable $e) { $item['erreur'] = $e->getMessage(); }
            $out[] = $item;
        }
        return $out;
    }
    /** Pointage automatique et nettoyages : chaque société active, l'une après l'autre (cron). */
    public static function pourChaque(callable $fn): array {
        $res = []; $rows = self::liste();
        if (!$rows) { Store::setPrefix(''); self::$code = ''; return ['' => $fn('')]; }
        foreach ($rows as $c) {
            if ($c['statut'] === 'suspendu') continue;
            $l = self::licenceInfo($c); if ($l && $l['restant'] < 0) continue; // consultation seule ou bloquée : rien d'automatique
            try { $res[$c['code']] = self::chez($c, fn() => $fn($c['code'])); } catch (Throwable $e) { error_log('cron ' . $c['code'] . ' : ' . $e->getMessage()); $res[$c['code']] = ['erreur' => $e->getMessage()]; }
        }
        return $res;
    }
    /** Contact de l'éditeur, montré aux clients (onglet « À propos »). */
    public static function contact(): array {
        $d = conf('editeur', []);
        return Store::withPrefixe('', fn() => ['nom' => Props::get('EDITEUR_NOM') ?? ($d['nom'] ?? CFG()['EDITEUR']), 'email' => Props::get('EDITEUR_EMAIL') ?? ($d['email'] ?? ''), 'tel' => Props::get('EDITEUR_TEL') ?? ($d['tel'] ?? '')]);
    }
    public static function setContact(array $u, ?array $o): array {
        self::requireOwner($u); $o = $o ?? []; $email = trim((string)($o['email'] ?? ''));
        if ($email !== '' && !Format::validEmail($email)) throw httpErr('E-mail invalide');
        Store::withPrefixe('', function () use ($o, $email) { Props::set('EDITEUR_NOM', trim((string)($o['nom'] ?? ''))); Props::set('EDITEUR_EMAIL', $email); Props::set('EDITEUR_TEL', trim((string)($o['tel'] ?? ''))); });
        return self::contact();
    }
    /** Message de bienvenue (lien, code, mot de passe provisoire) envoyé par e-mail. */
    public static function envoyerMessage(array $u, $to, $message, $nom = ''): array {
        self::requireOwner($u); $to = strtolower(trim((string)$to)); $message = trim((string)$message);
        if (!Format::validEmail($to)) throw httpErr('Adresse e-mail invalide');
        if (mb_strlen($message) < 10 || mb_strlen($message) > 3000) throw httpErr('Message vide ou trop long');
        Mail::send(['to' => $to, 'replyTo' => self::contact()['email'] ?: null, 'cta' => ['label' => 'Ouvrir Sijil', 'url' => Mail::shell()], 'subject' => 'Votre espace Sijil' . ($nom ? ' — ' . mb_substr((string)$nom, 0, 80) : ''), 'body' => $message]);
        return ['envoye' => true, 'to' => $to];
    }
    /** Pour la page d'accueil : nom de la société (et contrôle de la licence) d'après son code. */
    public static function resolve($code): array {
        $code = self::norm($code); if (!self::multi()) return ['nom' => '', 'exec_url' => '']; if ($code === '') throw httpErr('Code entreprise requis');
        $c = self::trouver($code); if (!$c) self::echecCode(); self::verifierLicence($c); self::$licence = null; return ['nom' => $c['nom'], 'exec_url' => ''];
    }
}
