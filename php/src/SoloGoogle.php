<?php
/**
 * Sijil Solo : connexion facultative avec Google (même effet que le lien de confirmation par e-mail, sans attendre de message). Google a déjà vérifié l'adresse
 * (e-mail_verified) : le jeton d'identité (JWT RS256) est vérifié ICI (signature avec les certificats publics de Google, émetteur, audience = notre identifiant client,
 * expiration, nonce à usage unique). Seules les adresses qu'aucune entreprise ne connaît ouvrent un espace solo ; les autres sont orientées vers leur entreprise.
 * Désactivé tant que l'éditeur n'a pas saisi l'identifiant client Google (carte « Sijil Solo » de la console, ou `google_client_id` dans config.php).
 */
final class SoloGoogle {
    /** Fournisseur de certificats (tests) : callable → [kid => PEM]. Par défaut : https://www.googleapis.com/oauth2/v1/certs, gardé 1 h. */
    public static $certs = null;
    const NONCE_TTL = 600;
    public static function clientId(): string {
        $c = trim((string)conf('google_client_id', ''));
        if ($c === '') { try { $c = trim((string)Store::withPrefixe('', fn() => Props::get('GOOGLE_CLIENT_ID'))); } catch (Throwable $e) { $c = ''; } }
        return preg_match('/^[0-9]+-[a-z0-9_]+\.apps\.googleusercontent\.com$/i', $c) ? $c : '';
    }
    private static function ip(): string { return md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local')); }
    /** Début : identifiant client et nonce à usage unique pour le bouton Google (vide si Google n'est pas réglé ou si le solo est fermé). */
    public static function debut(): array {
        if (!SoloAcces::actif() || self::clientId() === '') return ['client_id' => ''];
        if (!Format::allow('SGD_' . self::ip(), 60, 3600)) throw httpErr('Trop de demandes, réessayez plus tard');
        $nonce = bin2hex(random_bytes(16)); Cache::put('SGN_' . hash('sha256', $nonce), '1', self::NONCE_TTL);
        return ['client_id' => self::clientId(), 'nonce' => $nonce];
    }
    private static function b64($s): string { $s = strtr((string)$s, '-_', '+/'); $r = base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true); return $r === false ? '' : $r; }
    private static function certificats(): array {
        if (is_callable(self::$certs)) return (self::$certs)();
        $v = Cache::get('SGC_CERTS'); $j = $v ? json_decode($v, true) : null;
        if (!is_array($j) || !$j) {
            $ctx = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true]]);
            $txt = @file_get_contents('https://www.googleapis.com/oauth2/v1/certs', false, $ctx); $j = $txt ? json_decode($txt, true) : null;
            if (!is_array($j) || !$j) throw httpErr('Connexion Google momentanément indisponible : utilisez le lien envoyé par e-mail');
            Cache::put('SGC_CERTS', json_encode($j), 3600);
        }
        return $j;
    }
    /** Vérifie le jeton d'identité et renvoie ses revendications ; lève une erreur sinon. */
    public static function verifier(string $jwt, string $nonce): array {
        $p = explode('.', $jwt); $refus = httpErr('Connexion Google refusée', 'GOOGLE');
        if (count($p) !== 3 || strlen($jwt) > 4096) throw $refus;
        $h = json_decode(self::b64($p[0]), true); $c = json_decode(self::b64($p[1]), true); $sig = self::b64($p[2]);
        if (!is_array($h) || !is_array($c) || $sig === '' || ($h['alg'] ?? '') !== 'RS256' || empty($h['kid'])) throw $refus;
        $certs = self::certificats(); $pem = $certs[$h['kid']] ?? null; if (!is_string($pem) || $pem === '') throw $refus;
        if (openssl_verify($p[0] . '.' . $p[1], $sig, $pem, OPENSSL_ALGO_SHA256) !== 1) throw $refus;
        $now = time();
        if (!in_array($c['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)) throw $refus;
        if (($c['aud'] ?? '') !== self::clientId() || self::clientId() === '') throw $refus;
        if ((int)($c['exp'] ?? 0) <= $now || (int)($c['iat'] ?? 0) > $now + 300) throw $refus;
        if (!in_array($c['email_verified'] ?? false, [true, 'true'], true)) throw httpErr("Cette adresse Google n'est pas vérifiée", 'GOOGLE');
        $email = mb_strtolower(trim((string)($c['email'] ?? ''))); if (!Format::validEmail($email) || mb_strlen($email) > 120) throw $refus;
        $kn = 'SGN_' . hash('sha256', $nonce); $ok = $nonce !== '' && Cache::get($kn) !== null; Cache::remove($kn);   // usage unique, même si la suite échoue
        if (!$ok || !hash_equals($nonce, (string)($c['nonce'] ?? ''))) throw httpErr('Connexion Google expirée : recommencez', 'GOOGLE');
        $c['email'] = $email; return $c;
    }
    /** Connexion : { etat:'solo', token, user } ou, si l'adresse appartient à une entreprise, { etat, … } sans session (orientation seulement). */
    public static function connexion($credential, $nonce): array {
        if (!SoloAcces::actif()) throw httpErr("Sijil Solo n'est pas encore ouvert");
        if (self::clientId() === '') throw httpErr("La connexion Google n'est pas activée");
        if (!Format::allow('SGC_' . self::ip(), 20, 3600) || !Format::allow('SGC_ALL', 600, 3600)) throw httpErr('Trop de tentatives, réessayez plus tard');
        $c = self::verifier((string)$credential, (string)$nonce);
        $r = EmailEspaces::calculer($c['email']);
        if ($r['etat'] === 'solo') return ['etat' => 'solo'] + SoloEspace::ouvrirSession($c['email']);
        return $r + ['email' => $c['email']];
    }
    public static function enregistrer(array $u, $id): array {
        Tenants::requireOwner($u); $id = trim((string)$id);
        if ($id !== '' && !preg_match('/^[0-9]+-[a-z0-9_]+\.apps\.googleusercontent\.com$/i', $id)) throw httpErr('Identifiant client Google invalide (forme : 123456789-abc.apps.googleusercontent.com)');
        Store::withPrefixe('', fn() => $id === '' ? Props::delete('GOOGLE_CLIENT_ID') : Props::set('GOOGLE_CLIENT_ID', $id));
        return SoloAcces::reglage($u);
    }
}
