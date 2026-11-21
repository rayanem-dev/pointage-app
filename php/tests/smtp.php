<?php
// Réglages de messagerie de la console de l'éditeur : droits, mot de passe jamais renvoyé (chiffré en base), priorité sur config.php, retour à config.php, e-mail d'essai.
// SIJIL_CONFIG=/chemin/config-test.php php tests/smtp.php   (la base de TEST est vidée ! la config doit avoir 'mail_capture' => true)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur');
$te = appel(null, 'login', ['editeur@t.fr', 'editeurpw1', ''])['data']['token'];
appel($te, 'clientCreate', [['code' => 'ACME', 'nom' => 'ACME SARL', 'admin_email' => 'admin@acme.fr', 'admin_password' => 'acmepw123']]);
$ta = appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME'])['data']['token'];

$g = appel($te, 'smtpGet'); verif($g['ok'] && $g['data']['host'] === '' && $g['data']['pass_set'] === false, 'au départ : rien de saisi');
verif(!appel($ta, 'smtpGet')['ok'] && !appel($ta, 'smtpSave', [['host' => 'x.example.com']])['ok'] && !appel($ta, 'smtpTest')['ok'], 'réservé à l\'éditeur');
verif(!appel($te, 'smtpSave', [['host' => 'mauvais host!', 'port' => 465]])['ok'], 'serveur invalide refusé');
verif(!appel($te, 'smtpSave', [['host' => 'mail.exemple.com', 'port' => 0]])['ok'], 'port invalide refusé');
verif(!appel($te, 'smtpSave', [['host' => 'mail.exemple.com', 'port' => 465, 'from' => 'pas-un-mail']])['ok'], 'expéditeur invalide refusé');
$s = appel($te, 'smtpSave', [['host' => 'mail.exemple.com', 'port' => 465, 'secure' => 'ssl', 'user' => 'noreply@exemple.com', 'pass' => 'secret-Pw1', 'from' => 'noreply@exemple.com']]);
verif($s['ok'] && $s['data']['host'] === 'mail.exemple.com' && $s['data']['pass_set'] === true && $s['data']['source'] === 'console', 'réglages enregistrés');
verif(strpos(json_encode(appel($te, 'smtpGet')), 'secret-Pw1') === false, 'le mot de passe n\'est jamais renvoyé');
$brut = Store::withPrefixe('', fn() => Props::get('SMTP_PASS'));
verif($brut !== null && $brut !== '' && strpos($brut, 'secret-Pw1') === false, 'mot de passe chiffré en base');
verif(Mail::reglages()['smtp']['pass'] === 'secret-Pw1' && Mail::reglages()['from'] === 'noreply@exemple.com', 'Mail utilise les réglages de la console');
appel($te, 'smtpSave', [['host' => 'mail.exemple.com', 'port' => 587, 'secure' => 'tls', 'user' => 'noreply@exemple.com', 'pass' => '', 'from' => 'noreply@exemple.com']]);
verif(Mail::reglages()['smtp']['pass'] === 'secret-Pw1' && Mail::reglages()['smtp']['port'] === 587, 'mot de passe vide = ancien conservé');
appel($te, 'editeurContactSave', [['nom' => 'Ed', 'email' => 'ed@t.fr', 'tel' => '']]);
Mail::$sent = []; $t = appel($te, 'smtpTest'); verif($t['ok'] && $t['data']['to'] === 'editeur@t.fr' && count(Mail::$sent) === 1, 'e-mail d\'essai envoyé à l\'éditeur');
$s = appel($te, 'smtpSave', [['host' => '']]);
verif($s['ok'] && $s['data']['host'] === '' && $s['data']['pass_set'] === false && Store::withPrefixe('', fn() => Props::get('SMTP_PASS')) === null && Mail::reglages()['smtp'] === null, 'serveur vide : retour à config.php (réglages et mot de passe effacés)');
echo "smtp : $ok contrôles réussis, $ko échec(s)\n"; exit($ko ? 1 : 0);
