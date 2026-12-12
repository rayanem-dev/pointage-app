<?php
/** E-mails de Sijil : gabarit unique aux couleurs de l'application ; envoi par mail() ou par SMTP (config.php). */
final class Mail {
    const BLEU = '#16598D'; const BLEU2 = '#0E4377'; const FOND = '#F3F6FA';
    private static function esc($t): string { return htmlspecialchars((string)($t ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    /** Adresse publique de l'application. L'ancienne adresse (dossier /sijil du site de la vitrine, qui entre en conflit avec l'application installée de la vitrine) est remplacée par l'adresse définitive, un sous-domaine par application. */
    public static function shell(): string {
        $u = rtrim((string)conf('app_url', ''), '/');
        if ($u === '' || preg_match('#^https?://(www\.)?jawladev\.com/sijil$#i', $u)) $u = rtrim((string)CFG()['APP_SHELL_URL'], '/');
        return $u . '/';
    }
    /** Lien d'ouverture de l'application pour l'espace courant : « ?c=CODE » remplit le code entreprise à la connexion. */
    public static function lien(): string { return Tenants::lien(Tenants::codeActuel()); }
    private static function copyright(): string {
        $c = (string)CFG()['COPYRIGHT']; $m = (string)(CFG()['MARQUE'] ?? ''); $i = $m !== '' ? mb_strpos($c, $m) : false;
        if ($i === false) return self::esc($c);
        return self::esc(mb_substr($c, 0, $i)) . '<a href="' . self::esc(CFG()['MARQUE_URL']) . '" target="_blank" rel="noopener" style="color:' . self::BLEU . '">' . self::esc($m) . '</a>' . self::esc(mb_substr($c, $i + mb_strlen($m)));
    }
    private static function texteVersHtml(string $t): string {
        $h = self::esc($t);
        $h = preg_replace_callback('~(https?://[^\s<]+)~', function ($m) { $u = $m[1]; $fin = preg_match('/[.,;)]$/', $u) ? substr($u, -1) : ''; $url = $fin !== '' ? substr($u, 0, -1) : $u; return '<a href="' . $url . '" style="color:' . self::BLEU . '">' . $url . '</a>' . $fin; }, $h);
        return str_replace("\n", '<br>', $h);
    }
    public static function html(array $o): string {
        $contenu = $o['html'] ?? ('<div style="font-size:15px;line-height:1.55;color:#1f2933">' . self::texteVersHtml($o['body'] ?? '') . '</div>');
        $b = self::BLEU; $b2 = self::BLEU2; $f = self::FOND; $shell = self::shell();
        $bouton = !empty($o['cta']['url']) ? '<table role="presentation" cellspacing="0" cellpadding="0" style="margin:22px 0 4px"><tr><td style="background:' . $b . ';border-radius:8px"><a href="' . self::esc($o['cta']['url']) . '" style="display:inline-block;padding:12px 24px;color:#ffffff;font-weight:bold;font-size:15px;text-decoration:none">' . self::esc($o['cta']['label'] ?? 'Ouvrir Sijil') . '</a></td></tr></table>' : '';
        $code = !empty($o['code']) ? '<div style="margin:18px 0;text-align:center"><span style="display:inline-block;background:' . $f . ';border:2px dashed ' . $b . ';border-radius:10px;padding:12px 26px;font-size:30px;letter-spacing:8px;font-weight:bold;color:' . $b2 . '">' . self::esc($o['code']) . '</span></div>' : '';
        $societe = !empty($o['societe']) ? '<tr><td style="padding:14px 24px 0;color:#5b6b7d;font-size:12px;text-transform:uppercase;letter-spacing:.8px">' . self::esc($o['societe']) . '</td></tr>' : '';
        return '<!doctype html><html><body style="margin:0;padding:0;background:' . $f . ';font-family:Arial,Helvetica,sans-serif">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:' . $f . ';padding:24px 12px"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dde4ee">'
            . '<tr><td style="background:' . $b . ';background-image:linear-gradient(100deg,' . $b . ',' . $b2 . ');padding:18px 24px"><div style="color:#ffffff;font-size:22px;font-weight:bold;letter-spacing:.5px">Sijil</div><div style="color:#ffffff;font-size:12px;opacity:.85">Pointage et suivi du personnel</div></td></tr>'
            . $societe
            . '<tr><td style="padding:' . (!empty($o['societe']) ? '8' : '22') . 'px 24px 22px">' . $contenu . $code . $bouton . '</td></tr>'
            . '<tr><td style="background:' . $f . ';padding:14px 24px;color:#7a8794;font-size:12px;line-height:1.5;border-top:1px solid #e6ecf3"><b style="color:' . $b . '">Sijil</b><br>' . self::copyright() . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }
    // ----- Réglages d'envoi saisis dans la console de l'éditeur (prioritaires), sinon config.php (« smtp », « mail_from ») -----
    private static function cle(): string { return hash('sha256', 'sijil-smtp|' . json_encode(conf('db', [])) . '|' . (string)conf('cron_key', ''), true); }
    private static function chiffrer(string $t): string { $iv = random_bytes(12); $c = openssl_encrypt($t, 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, $iv, $tag); return base64_encode($iv . $tag . $c); }
    private static function dechiffrer(string $t): string { $b = base64_decode($t, true); if ($b === false || strlen($b) < 29) return ''; $r = openssl_decrypt(substr($b, 28), 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16)); return $r === false ? '' : $r; }
    /** Réglages effectifs : ['from'=>…, 'smtp'=>[host,port,secure,user,pass]|null, 'source'=>'console'|'config'|'serveur']. */
    public static function reglages(): array {
        $p = Store::withPrefixe('', fn() => Props::prefix('SMTP_') + Props::prefix('MAIL_FROM'));
        $from = (string)($p['MAIL_FROM'] ?? '') ?: (string)conf('mail_from', 'noreply@localhost');
        if (!empty($p['SMTP_HOST'])) return ['from' => $from, 'source' => 'console', 'smtp' => ['host' => $p['SMTP_HOST'], 'port' => (int)($p['SMTP_PORT'] ?? 0) ?: null, 'secure' => $p['SMTP_SECURE'] ?? 'ssl', 'user' => $p['SMTP_USER'] ?? '', 'pass' => self::dechiffrer((string)($p['SMTP_PASS'] ?? ''))]];
        $c = conf('smtp'); $ok = is_array($c) && !empty($c['host']);
        return ['from' => $from, 'source' => $ok ? 'config' : 'serveur', 'smtp' => $ok ? $c : null];
    }
    /** Pour l'écran : jamais le mot de passe, seulement s'il est renseigné. */
    public static function reglagesGet(): array {
        $r = self::reglages(); $s = $r['smtp'] ?? [];
        return ['host' => (string)($s['host'] ?? ''), 'port' => (int)($s['port'] ?? 0) ?: 465, 'secure' => (string)($s['secure'] ?? 'ssl'), 'user' => (string)($s['user'] ?? ''), 'pass_set' => !empty($s['pass']), 'from' => $r['from'], 'source' => $r['source']];
    }
    public static function reglagesSave(array $o): array {
        $host = trim((string)($o['host'] ?? ''));
        if ($host !== '' && !preg_match('/^[A-Za-z0-9.-]{3,190}$/', $host)) throw httpErr('Serveur de messagerie invalide');
        $secure = strtolower((string)($o['secure'] ?? 'ssl')); if (!in_array($secure, ['ssl', 'tls', ''], true)) throw httpErr('Chiffrement invalide');
        $port = (int)($o['port'] ?? 0); if ($host !== '' && ($port < 1 || $port > 65535)) throw httpErr('Port invalide');
        $from = trim((string)($o['from'] ?? '')); if ($from !== '' && !Format::validEmail($from)) throw httpErr("Adresse d'expéditeur invalide");
        $user = trim((string)($o['user'] ?? ''));
        Store::withPrefixe('', function () use ($host, $secure, $port, $from, $user, $o) {
            if ($host === '') { foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS', 'MAIL_FROM'] as $k) Props::delete($k); return; } // champ serveur vide = retour à config.php
            Props::set('SMTP_HOST', $host); Props::set('SMTP_PORT', (string)$port); Props::set('SMTP_SECURE', $secure); Props::set('SMTP_USER', $user); Props::set('MAIL_FROM', $from);
            $pw = (string)($o['pass'] ?? ''); if ($pw !== '') Props::set('SMTP_PASS', self::chiffrer($pw)); // mot de passe vide = on garde l'ancien
        });
        return self::reglagesGet();
    }

    /** Messages envoyés pendant les tests (config « mail_capture ») au lieu d'être expédiés. */
    public static array $sent = [];
    private static function masquer(string $a): string { $a = trim($a); $i = strpos($a, '@'); return $i === false ? mb_substr($a, 0, 2) . '***' : mb_substr($a, 0, 2) . '***' . substr($a, $i); }
    /** Journal des envois utiles au diagnostic (« je ne reçois rien ») : consultable par l'éditeur, adresses masquées, 40 derniers événements. */
    public static function journaliser(string $type, string $to, string $detail = '', string $societe = ''): void {
        try {
            Store::withPrefixe('', function () use ($type, $to, $detail, $societe) {
                $j = json_decode((string)(Props::get('MAIL_JOURNAL') ?? ''), true); if (!is_array($j)) $j = [];
                array_unshift($j, ['le' => nowIso(), 'type' => $type, 'a' => self::masquer($to), 'societe' => $societe, 'detail' => mb_substr($detail, 0, 160)]);
                Props::set('MAIL_JOURNAL', json_encode(array_slice($j, 0, 40), JSON_UNESCAPED_UNICODE));
            });
        } catch (Throwable $e) { error_log('Journal des e-mails : ' . $e->getMessage()); }
    }
    public static function journal(): array { return Store::withPrefixe('', function () { $j = json_decode((string)(Props::get('MAIL_JOURNAL') ?? ''), true); return is_array($j) ? $j : []; }); }
    public static function send(array $o): bool {
        if (Demo::isDemo()) { error_log('Démonstration : e-mail non envoyé (' . ($o['subject'] ?? '') . ')'); return false; } // jamais d'e-mail réel depuis la démonstration
        $reg = self::reglages(); $from = $reg['from']; $name = 'Sijil';
        if (conf('mail_capture')) { self::$sent[] = $o; return true; }
        $boundary = 'b' . bin2hex(random_bytes(8));
        $headers = ['MIME-Version: 1.0', 'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>', 'Content-Type: multipart/alternative; boundary="' . $boundary . '"'];
        if (!empty($o['replyTo'])) $headers[] = 'Reply-To: ' . $o['replyTo'];
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($o['body'] ?? '')) . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode(self::html($o))) . "--$boundary--";
        $subject = '=?UTF-8?B?' . base64_encode($o['subject'] ?? '') . '?=';
        $smtp = $reg['smtp'];
        try {
            if (is_array($smtp) && !empty($smtp['host'])) { self::smtp($smtp, $from, (string)$o['to'], $subject, $body, $headers); return true; } // serveur SMTP (console de l'éditeur, sinon config.php)
            $ok = @mail($o['to'], $subject, $body, implode("\r\n", $headers));
            if (!$ok) throw httpErr("Envoi de l'e-mail impossible (vérifiez la configuration du serveur de messagerie)");
            return true;
        } catch (Throwable $e) { self::journaliser('echec', (string)($o['to'] ?? ''), (string)($o['subject'] ?? '') . ' : ' . $e->getMessage(), Tenants::code()); throw $e; }
    }

    /** Réponse SMTP (éventuellement sur plusieurs lignes « 250-… » puis « 250 … ») : renvoie le code, lève une erreur si différent de l'attendu. */
    private static function smtpLire($fp, array $attendu): string {
        $rep = '';
        while (($ligne = fgets($fp, 1024)) !== false) { $rep .= $ligne; if (strlen($ligne) < 4 || $ligne[3] !== '-') break; }
        $code = substr($rep, 0, 3);
        if (!in_array($code, $attendu, true)) { error_log('SMTP : réponse inattendue « ' . trim($rep) . ' »'); throw httpErr("Envoi de l'e-mail impossible (le serveur de messagerie a refusé le message : vérifiez le réglage SMTP)"); }
        return $rep;
    }
    private static function smtpCmd($fp, string $cmd, array $attendu): string { fwrite($fp, $cmd . "\r\n"); return self::smtpLire($fp, $attendu); }
    /**
     * Envoi par un serveur SMTP : conf('smtp') = ['host' => 'mail.votre-domaine.dz', 'port' => 465, 'secure' => 'ssl' (port 465) | 'tls' (STARTTLS, port 587) | '', 'user' => 'noreply@votre-domaine.dz', 'pass' => '…'].
     * La boîte e-mail (user) est créée dans l'espace d'hébergement ; l'expéditeur (mail_from) doit être cette adresse ou en dépendre.
     */
    private static function smtp(array $c, string $from, string $to, string $subject, string $body, array $headers): void {
        $host = (string)$c['host']; $secure = strtolower((string)($c['secure'] ?? '')); $port = (int)($c['port'] ?? ($secure === 'ssl' ? 465 : 587));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) { error_log("SMTP : connexion à $host:$port impossible ($errstr)"); throw httpErr("Envoi de l'e-mail impossible (connexion au serveur de messagerie impossible)"); }
        stream_set_timeout($fp, 20);
        try {
            self::smtpLire($fp, ['220']);
            $nomHote = preg_replace('/[^A-Za-z0-9.-]/', '', parse_url((string)conf('app_url', ''), PHP_URL_HOST) ?: 'localhost') ?: 'localhost';
            self::smtpCmd($fp, 'EHLO ' . $nomHote, ['250']);
            if ($secure === 'tls') {
                self::smtpCmd($fp, 'STARTTLS', ['220']);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw httpErr("Envoi de l'e-mail impossible (connexion sécurisée refusée par le serveur de messagerie)");
                self::smtpCmd($fp, 'EHLO ' . $nomHote, ['250']);
            }
            if (!empty($c['user'])) {
                self::smtpCmd($fp, 'AUTH LOGIN', ['334']);
                self::smtpCmd($fp, base64_encode((string)$c['user']), ['334']);
                self::smtpCmd($fp, base64_encode((string)($c['pass'] ?? '')), ['235']);
            }
            self::smtpCmd($fp, 'MAIL FROM:<' . $from . '>', ['250']);
            self::smtpCmd($fp, 'RCPT TO:<' . $to . '>', ['250', '251']);
            self::smtpCmd($fp, 'DATA', ['354']);
            $entetes = array_merge($headers, ['To: ' . $to, 'Subject: ' . $subject, 'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $nomHote . '>']);
            $msg = str_replace("\n", "\r\n", str_replace("\r\n", "\n", implode("\r\n", $entetes) . "\r\n\r\n" . $body));
            $msg = preg_replace('/^\./m', '..', $msg); // transparence du point (RFC 5321)
            fwrite($fp, $msg . "\r\n.\r\n");
            self::smtpLire($fp, ['250']);
            @self::smtpCmd($fp, 'QUIT', ['221']);
        } finally { fclose($fp); }
    }
}
