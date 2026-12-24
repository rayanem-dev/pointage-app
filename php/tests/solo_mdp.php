<?php
// Sijil Solo : mot de passe facultatif.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_mdp.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
function jeton(): string { foreach (array_reverse(Mail::$sent) as $m) if (preg_match('#\?solo=([a-f0-9]{48})#', (string)($m['body'] ?? ''), $x)) return $x[1]; return ''; }
function nouveauSolo(string $email): string { global $pdo; $pdo->exec("DELETE FROM cache WHERE k LIKE 'SL%'"); appel(null, 'soloLien', [$email]); $r = appel(null, 'soloVerifier', [jeton()]); return $r['ok'] ? $r['data']['token'] : ''; }
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true; $auj = Dates::today();
$png = function (int $w, int $h, bool $bruit = false) { $im = imagecreatetruecolor($w, $h); if ($bruit) for ($i = 0; $i < $w * $h / 4; $i++) imagesetpixel($im, random_int(0, $w - 1), random_int(0, $h - 1), random_int(0, 0xFFFFFF)); else imagefill($im, 0, 0, 0x3366AA); ob_start(); imagepng($im); return 'data:image/png;base64,' . base64_encode((string)ob_get_clean()); };
$jpeg = function (int $w, int $h) { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, 0xCC8833); ob_start(); imagejpeg($im, null, 80); return 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean()); };

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$sa = nouveauSolo('a@solo.fr'); $sb = nouveauSolo('b@solo.fr');
// 1. profil

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$sa = nouveauSolo('a@solo.fr'); $sb = nouveauSolo('b@solo.fr');
$vide = fn() => $pdo->exec("DELETE FROM cache WHERE k LIKE 'SLM%' OR k LIKE 'SLA%'");
// 1. sans mot de passe défini : la connexion par mot de passe est refusée, sans révéler pourquoi
verif(donnees(appel($sa, 'soloMoi'), 'moi')['mdp'] === false, 'aucun mot de passe au départ');
$r = appel(null, 'soloConnexion', ['a@solo.fr', 'azerty123']); verif(!$r['ok'] && strpos($r['error'], 'lien de confirmation') !== false, 'refus sans mot de passe défini');
$r2 = appel(null, 'soloConnexion', ['inconnu@solo.fr', 'azerty123']); verif(!$r2['ok'] && $r2['error'] === $r['error'], 'même message pour une adresse inconnue');
// 2. définir : 8 caractères au moins, jamais renvoyé, jamais en clair
verif(!appel($sa, 'soloMotDePasseSave', ['', 'court'])['ok'], 'mot de passe trop court refusé');
verif(!appel($sa, 'soloMotDePasseSave', ['', str_repeat('x', 80)])['ok'], 'mot de passe trop long refusé');
verif(donnees(appel($sa, 'soloMotDePasseSave', ['', 'MonMotDePasse1']), 'définir')['mdp'] === true, 'mot de passe défini (session ouverte par lien : sans l\'ancien)');
verif(donnees(appel($sa, 'soloMoi'), 'moi 2')['mdp'] === true, '« moi » indique qu\'un mot de passe existe');
verif(strpos(json_encode(donnees(appel($sa, 'soloMoi'), 'x')) . json_encode(donnees(appel($sa, 'soloExport'), 'export')), '$2y$') === false, 'le condensat ne sort jamais (moi, export)');
$h = (string)$pdo->query("SELECT mdp FROM solos WHERE email='a@solo.fr'")->fetchColumn(); verif(strpos($h, '$2y$') === 0 && strpos($h, 'MonMotDePasse1') === false, 'stocké sous forme de condensat bcrypt');
// 3. connexion par mot de passe
$vide(); $c = appel(null, 'soloConnexion', ['A@Solo.fr ', 'MonMotDePasse1']); verif($c['ok'] && !empty($c['data']['token']) && $c['data']['user']['role'] === 'solo', 'connexion réussie (adresse insensible à la casse)');
$tp = $c['data']['token']; verif(donnees(appel($tp, 'soloMoi'), 'moi tp')['email'] === 'a@solo.fr', 'la session est bien celle du compte');
verif(!appel($tp, 'me')['ok'], 'une session solo n\'ouvre aucun appel d\'entreprise');
verif(!appel(null, 'soloConnexion', ['a@solo.fr', 'mauvais'])['ok'] && !appel(null, 'soloConnexion', ['b@solo.fr', 'MonMotDePasse1'])['ok'], 'mauvais mot de passe ou autre compte : refusé');
// 4. session ouverte AVEC le mot de passe : l'ancien est exigé pour changer ou retirer
verif(!appel($tp, 'soloMotDePasseSave', ['faux', 'NouveauMdp123'])['ok'], 'changer sans le bon ancien : refusé');
verif(appel($tp, 'soloMotDePasseSave', ['MonMotDePasse1', 'NouveauMdp123'])['ok'], 'changer avec l\'ancien');
verif(!appel(null, 'soloConnexion', ['a@solo.fr', 'MonMotDePasse1'])['ok'] && appel(null, 'soloConnexion', ['a@solo.fr', 'NouveauMdp123'])['ok'], 'l\'ancien ne marche plus, le nouveau oui');
// 5. mot de passe oublié : le lien de confirmation ouvre une session qui peut le réinitialiser sans l'ancien
$sa2 = nouveauSolo('a@solo.fr'); verif(appel($sa2, 'soloMotDePasseSave', ['', 'Reinit12345'])['ok'] && appel(null, 'soloConnexion', ['a@solo.fr', 'Reinit12345'])['ok'], 'réinitialisation après connexion par lien');
// 6. retirer
$tp2 = appel(null, 'soloConnexion', ['a@solo.fr', 'Reinit12345'])['data']['token'];
verif(appel($tp2, 'soloMotDePasseSave', ['Reinit12345', ''])['ok'] && donnees(appel($sa2, 'soloMoi'), 'moi 3')['mdp'] === false && !appel(null, 'soloConnexion', ['a@solo.fr', 'Reinit12345'])['ok'], 'mot de passe retiré : la connexion par mot de passe se referme');
// 7. limites : 10 essais par heure et par adresse (le compteur survit aux échecs)
$vide(); $n = 0; for ($i = 0; $i < 14; $i++) { $x = appel(null, 'soloConnexion', ['b@solo.fr', 'faux' . $i]); if (!$x['ok'] && strpos($x['error'], 'Trop') !== false) $n++; }
verif($n >= 3, 'au-delà de 10 essais par heure : « Trop de tentatives »');
$vide();
// 8. l'entreprise garde la priorité : une adresse devenue celle d'un agent ne passe plus par le mot de passe solo
appel($sb, 'soloMotDePasseSave', ['', 'MdpDeBeatrice1']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'création ALPHA');
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];
donnees(appel($ta, 'agentCreate', [['nom' => 'BEA', 'email' => 'b@solo.fr', 'role' => 'agent', 'password' => 'demo1234']]), 'agent'); Tenants::useSans();
verif(!appel(null, 'soloConnexion', ['b@solo.fr', 'MdpDeBeatrice1'])['ok'], 'adresse devenue celle d\'une entreprise : connexion solo refusée');
// 9. démonstration : on ne change pas son mot de passe
$d = donnees(appel(null, 'soloDemo'), 'démo')['token']; verif(!appel($d, 'soloMotDePasseSave', ['', 'DemoMotDePasse1'])['ok'], 'démonstration : refusé');
verif(!appel(null, 'soloConnexion', [SoloEspace::DEMO_EMAIL, 'DemoMotDePasse1'])['ok'], 'démonstration : pas de connexion par mot de passe');
echo "Sijil Solo, mot de passe : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
