<?php
/**
 * API d'administration JawlaDev (lecture seule, version 1) : liste des clients et licences de cette application multisite, pour la console https://jawladev.com/admin.
 * Séparée de tout le reste : ne touche ni à l'authentification, ni au compte de l'éditeur, ni aux écrans, et n'écrit JAMAIS dans la base
 * (jetons à usage unique, compteur d'appels et journal sont de simples fichiers dans data/jawla-admin/).
 *   GET /jawla-admin/v1/ping     → {"api":1,"app":"sijil","version":"…"}
 *   GET /jawla-admin/v1/clients  → clients et licences (2000 au plus), sans mot de passe, utilisateur ni donnée métier.
 * Signature : en-têtes X-JD-Time (±120 s), X-JD-Nonce (16 à 64 caractères hexadécimaux, usage unique, gardé 5 minutes), X-JD-Sig = hex(HMAC-SHA256(clé,
 * METHODE \n chemin_reçu \n heure \n nonce \n sha256_hex(corps))). Clé : variable d'environnement JAWLA_ADMIN_KEY (ou « jawla_admin_key » de config.php, jamais dans le dépôt), 32 caractères au moins.
 * Réponses : 503 sans clé, 401 sans détail si la signature est mauvaise, 429 au-delà de 30 appels par minute. Pas de CORS, jamais de cache.
 */
final class JawlaAdmin {
    const TOLERANCE = 120; const NONCE_TTL = 300; const LIMITE_MINUTE = 30; const MAX_CLIENTS = 2000;
    /** @return array{0:int,1:?string} code HTTP et corps JSON (null = corps vide) */
    public static function repondre(string $methode, string $chemin, array $serveur, string $corps, ?string $cle, ?int $maintenant = null, ?string $dossier = null): array {
        $now = $maintenant ?? time();
        $dossier = $dossier ?? rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/jawla-admin';
        if ($cle === null || strlen($cle) < 32) return [503, null];                       // sans clé configurée : rien ne répond
        if (!self::https($serveur) && !conf('jawla_admin_http')) return [403, null];       // HTTPS seulement
        if (!self::dossier($dossier)) return [503, null];
        if (!self::cadence($dossier, $now)) { self::journal($dossier, $now, $chemin, 429); return [429, null]; }
        $route = preg_match('#/jawla-admin/v1/(clients|ping)/?$#', $chemin, $m) ? $m[1] : '';
        $t = (int)($serveur['HTTP_X_JD_TIME'] ?? 0); $n = (string)($serveur['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($serveur['HTTP_X_JD_SIG'] ?? '');
        if ($route === '' || abs($now - $t) > self::TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || $s === '') { self::journal($dossier, $now, $route ?: '?', 401); return [401, null]; }
        $attendu = hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $corps), $cle);
        if (!hash_equals($attendu, strtolower($s))) { self::journal($dossier, $now, $route, 401); return [401, null]; }
        if (!self::nonceNeuf($dossier, $n, $now)) { self::journal($dossier, $now, $route, 401); return [401, null]; }   // rejeu
        if ($methode !== 'GET') { self::journal($dossier, $now, $route, 405); return [405, null]; }
        try { $reponse = $route === 'ping' ? self::ping() : self::clients($now); }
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
    private static function dossier(string $d): bool { return (is_dir($d) || @mkdir($d, 0750, true) || is_dir($d)) && (is_dir($d . '/n') || @mkdir($d . '/n', 0750, true) || is_dir($d . '/n')); }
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
    private static function journal(string $d, int $now, string $route, int $code): void {
        $f = $d . '/appels.log'; if (@filesize($f) > 1048576) @rename($f, $f . '.1');
        @file_put_contents($f, gmdate('Y-m-d\TH:i:s\Z', $now) . ' ' . $route . ' ' . $code . "\n", FILE_APPEND | LOCK_EX);   // date, route et résultat : jamais la clé
    }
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
    public static function clients(int $now): array {
        $aujourdhui = date('Y-m-d', $now); $out = [];
        foreach (Store::withPrefixe('', fn() => Store::readTable('Clients')) as $c) {
            if ($c['classeur_id'] === '' || $c['code'] === 'DEMO') continue;   // ni l'espace de l'éditeur, ni la démonstration publique : seuls les vrais clients
            if (count($out) >= self::MAX_CLIENTS) break;
            $mail = self::mailDe($c);
            $nb = null; $derniere = null; $facturation = null;
            try {
                [$nb, $derniere, $facturation, $admin] = Tenants::dans($c['code'], function () {
                    $users = array_filter(Agents::list(), fn($a) => $a['actif'] === '1' && ($a['type'] ?? '') !== 'vehicule');
                    $der = ''; foreach ($users as $a) { $v = json_decode(Props::get('LC_MAIN_' . $a['id']) ?? '{}', true) ?: []; if (($v['last'] ?? '') > $der) $der = (string)$v['last']; }
                    $adm = ''; foreach ($users as $a) if ($a['role'] === 'admin' && $adm === '') $adm = (string)$a['email'];
                    return [count($users), $der, (Params::get()['facturation'] ?? '1') !== '0', $adm];
                });
                if ($mail === null && Format::validEmail($admin)) $mail = $admin;
            } catch (Throwable $e) { $nb = null; $derniere = null; $facturation = null; }
            $modules = ['pointage', 'demandes', 'documents']; if ($facturation !== false) $modules[] = 'facturation';
            $out[] = ['id' => $c['code'], 'nom' => $c['nom'], 'contact_email' => $mail,
                'licence' => ['type' => $c['statut'] === 'essai' ? 'essai' : 'autre', 'debut' => null, 'fin' => self::jour($c['fin_licence'] ?? ''), 'statut' => self::statut($c, $aujourdhui)],
                'utilisateurs' => $nb, 'limite_utilisateurs' => null, 'modules' => $facturation === null ? [] : $modules, 'cree' => self::jour($c['cree_le'] ?? ''),
                'derniere_connexion' => ($derniere ?? '') !== '' && strtotime($derniere) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($derniere)) : null];
        }
        return ['api' => 1, 'app' => 'sijil', 'version' => CFG()['VERSION'], 'generated' => gmdate('Y-m-d\TH:i:s\Z', $now), 'clients' => $out];
    }
    private static function mailDe(array $c): ?string { $m = trim((string)($c['contact'] ?? '')); return $m !== '' && Format::validEmail($m) && strlen($m) <= 120 ? strtolower($m) : null; }
}
