<?php
// Sijil Solo : ouverture par l'éditeur (contrôles préalables, interrupteur, fermeture sans perte).
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_ouverture.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
function jeton(): string { foreach (array_reverse(Mail::$sent) as $m) if (preg_match('#\?solo=([a-f0-9]{48})#', (string)($m['body'] ?? ''), $x)) return $x[1]; return ''; }
$dir = sys_get_temp_dir() . '/sijil_solo_ouv_' . getmypid(); $GLOBALS['SIJIL_CONFIG']['data_dir'] = $dir; @mkdir($dir, 0750, true);
unset($GLOBALS['SIJIL_CONFIG']['solo_actif']);
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'ALPHA');
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];

// 1. fermé par défaut ; réservé à l'éditeur
verif(!SoloAcces::actif(), 'fermé par défaut');
verif(!appel($ta, 'soloReglage')['ok'] && !appel($ta, 'soloReglageSave', [true])['ok'], 'réservé à l\'éditeur (pas l\'administrateur d\'une entreprise)');
$r = donnees(appel($te, 'soloReglage'), 'réglage'); verif($r['ouvert'] === false && $r['par_config'] === false && strpos($r['demo'], '?solo=demo') !== false, 'état « fermé » et lien de démonstration');
$ids = array_column($r['controles'], 'etat', 'id'); verif(isset($ids['messagerie'], $ids['adresse'], $ids['cron'], $ids['donnees'], $ids['cle'], $ids['tables']), 'six contrôles préalables');
// 2. sans messagerie réglée, ouverture refusée
verif(($ids['messagerie'] ?? '') === 'ko', 'sans serveur de messagerie : contrôle bloquant');
$x = appel($te, 'soloReglageSave', [true]); verif(!$x['ok'] && stripos($x['error'], 'messagerie') !== false && !SoloAcces::actif(), 'ouverture refusée tant que la messagerie n\'est pas réglée');
// 3. messagerie réglée : ouverture
donnees(appel($te, 'smtpSave', [['host' => 'smtp.test.local', 'port' => 465, 'secure' => 'ssl', 'user' => 'u', 'pass' => 'p', 'from' => 'noreply@test.local']]), 'réglage messagerie');
$r = donnees(appel($te, 'soloReglageSave', [true]), 'ouverture'); verif($r['ouvert'] === true && SoloAcces::actif() && isset($r['chiffres']), 'ouvert depuis la console, chiffres affichés');
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['solo'] === true, 'l\'écran de connexion annonce le solo');
// 4. le solo fonctionne sans config.php
appel(null, 'soloLien', ['libre@x.fr']); $t = donnees(appel(null, 'soloVerifier', [jeton()]), 'lien')['token'];
verif(appel($t, 'soloMoi')['ok'], 'un compte solo s\'ouvre');
donnees(appel($t, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => Dates::today()]]), 'rotation');
verif(Sauvegardes::espaces()['SOLO']['portee'] === 'solo', 'l\'espace de sauvegarde SOLO apparaît');
// 5. fermeture : sessions arrêtées, comptes conservés
$r = donnees(appel($te, 'soloReglageSave', [false]), 'fermeture'); verif($r['ouvert'] === false && !SoloAcces::actif(), 'fermé depuis la console');
$s = appel($t, 'soloMoi'); verif(!$s['ok'] && $s['code'] === 'SESSION', 'les sessions solo s\'arrêtent');
verif((int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = 'libre@x.fr'")->fetchColumn() === 1, 'le compte et ses données sont conservés');
verif(!appel(null, 'soloLien', ['autre@x.fr'])['ok'] && !isset(Sauvegardes::espaces()['SOLO']), 'plus de lien envoyé, plus d\'espace SOLO');
$r = donnees(appel($te, 'soloReglageSave', [true]), 'réouverture'); verif(appel($t, 'soloMoi')['ok'], 'réouvert : la session reprend, historique intact');
// 6. ouvert par config.php : la console ne peut pas fermer
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true; $x = appel($te, 'soloReglageSave', [false]); verif(!$x['ok'] && stripos($x['error'], 'config.php') !== false, 'ouvert par config.php : fermeture refusée depuis la console');
$r = donnees(appel($te, 'soloReglage'), 'réglage config'); verif($r['par_config'] === true && $r['ouvert'] === true, 'l\'écran indique « ouvert par config.php »');
echo "Sijil Solo, ouverture : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
