<?php
// Sijil Solo : pointage modifiable, Ramadan, fériés, entreprise et département.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_jours.php   (la base de TEST est vidée !)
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
donnees(appel($sa, 'soloRotationSave', [['rotation' => '28/28', 'statut' => 'T', 'depuis' => '2027-02-01', 'nom' => 'Aïcha']]), 'rotation');
// 1. Ramadan 2027 (8 février → 9 mars, veille de l'Aïd el-Fitr du 10 mars) et fériés avec leur type
$r = Holidays::ramadan('2027-02-01', '2027-03-31'); verif(count($r) === 1 && $r[0][0] >= '2027-02-07' && $r[0][0] <= '2027-02-09' && $r[0][1] === '2027-03-09', 'Ramadan 2027 : ' . json_encode($r));
$f = donnees(appel($sa, 'soloCalendrier', ['2027-03']), 'mars');
$j = []; foreach ($f['jours'] as $x) $j[$x['date']] = $x;
verif($j['2027-03-05']['ramadan'] === true && $j['2027-03-10']['ramadan'] === false, 'jours de Ramadan marqués, l\'Aïd ne l\'est plus');
verif($j['2027-03-10']['ferie_type'] === 'religieuse' && $j['2027-03-10']['ferie'] !== [], 'Aïd el-Fitr : férié religieux');
$m = donnees(appel($sa, 'soloCalendrier', ['2027-07']), 'juillet'); $k = []; foreach ($m['jours'] as $x) $k[$x['date']] = $x; verif($k['2027-07-05']['ferie_type'] === 'nationale' && $k['2027-07-05']['ramadan'] === false, 'fête de l\'indépendance : férié national');
// 2. pointage modifiable
$p0 = $j['2027-03-05']['statut']; $autre = $p0 === 'T' ? 'R' : 'T';
verif(donnees(appel($sa, 'soloJourSave', [['du' => '2027-03-05', 'statut' => $autre]]), 'jour')['jours'] === 1, 'un jour modifié');
$f = donnees(appel($sa, 'soloCalendrier', ['2027-03']), 'mars 2'); $j2 = []; foreach ($f['jours'] as $x) $j2[$x['date']] = $x;
verif($j2['2027-03-05']['statut'] === $autre && $j2['2027-03-05']['prevu'] === $p0 && $j2['2027-03-05']['modifie'] === true && $j2['2027-03-06']['modifie'] === false, 'le jour modifié garde son « prévu » et est signalé');
donnees(appel($sa, 'soloJourSave', [['du' => '2027-03-10', 'au' => '2027-03-12', 'statut' => 'ABS']]), 'absence'); $f = donnees(appel($sa, 'soloCalendrier', ['2027-03']), 'mars 3'); verif($f['jours'][10]['statut'] === 'ABS' && $f['jours'][11]['statut'] === 'ABS', 'absence sur une période');
donnees(appel($sa, 'soloJourSave', [['du' => '2027-03-05', 'statut' => '']]), 'retour au prévu'); $f = donnees(appel($sa, 'soloCalendrier', ['2027-03']), 'mars 4'); verif($f['jours'][4]['statut'] === $p0 && $f['jours'][4]['modifie'] === false, 'retour à la rotation prévue');
donnees(appel($sa, 'soloJourSave', [['du' => '2027-03-20', 'statut' => $f['jours'][19]['prevu']]]), 'identique'); verif((int)$pdo->query('SELECT COUNT(*) FROM solo_jours WHERE jour = "2027-03-20"')->fetchColumn() === 0, 'identique au prévu : rien n\'est retenu');
foreach ([['du' => '2027-13-01', 'statut' => 'T'], ['du' => '2027-03-05', 'au' => '2027-03-01', 'statut' => 'T'], ['du' => '2027-03-05', 'statut' => 'Z'], ['du' => '2027-01-01', 'au' => '2028-06-01', 'statut' => 'T']] as $x) verif(!appel($sa, 'soloJourSave', [$x])['ok'], 'refusé : ' . json_encode($x));
// 3. isolation entre comptes et suppression
donnees(appel($sb, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => '2027-03-01']]), 'rotation b');
$fb = donnees(appel($sb, 'soloCalendrier', ['2027-03']), 'b'); verif($fb['jours'][11]['statut'] !== 'ABS' || $fb['jours'][11]['prevu'] === 'ABS' || !$fb['jours'][11]['modifie'], 'les modifications d\'un compte ne sont pas chez un autre');
verif(!appel($sb, 'soloJourSave', [['du' => '2027-03-05', 'statut' => 'R']])['ok'] === false, 'b modifie les siens');
$n = (int)$pdo->query("SELECT COUNT(*) FROM solo_jours j JOIN solos s ON s.id = j.solo_id WHERE s.email = 'a@solo.fr'")->fetchColumn(); verif($n >= 3, 'trois jours d\'absence enregistrés pour a');
$d = donnees(appel(null, 'soloDemo'), 'démo')['token']; verif(!appel($d, 'soloJourSave', [['du' => '2027-03-05', 'statut' => 'R']])['ok'], 'démonstration : lecture seule');
// 4. entreprise et département facultatifs
$pr = donnees(appel($sa, 'soloProfilSave', [['entreprise' => ' ACME  SARL ', 'departement' => 'Maintenance']]), 'profil'); verif($pr['entreprise'] === 'ACME SARL' || $pr['entreprise'] === 'ACME  SARL', 'entreprise enregistrée') ; verif($pr['departement'] === 'Maintenance', 'département enregistré');
verif(donnees(appel($sa, 'soloMoi'), 'moi')['entreprise'] !== '' && donnees(appel($sb, 'soloMoi'), 'moi b')['entreprise'] === '', 'propre à chaque compte');
donnees(appel($sa, 'soloProfilSave', [['entreprise' => '', 'departement' => '']]), 'vidé'); verif(donnees(appel($sa, 'soloMoi'), 'moi 2')['entreprise'] === '', 'champs vidables');
$ex = json_encode(donnees(appel($sa, 'soloExport'), 'export')); verif(strpos($ex, 'departement') !== false, 'présents dans l\'export');
// 5. suppression du compte et sauvegarde / restauration
$sv = SoloEspace::exporterTout(); verif(isset($sv['solo_jours']) && count($sv['solo_jours']) >= 3, 'la sauvegarde contient les jours modifiés');
$ancienne = $sv; unset($ancienne['solo_jours']); verif(SoloEspace::importerTout($ancienne) >= 3, 'une sauvegarde sans solo_jours reste restaurable');
SoloEspace::importerTout($sv); verif((int)$pdo->query('SELECT COUNT(*) FROM solo_jours')->fetchColumn() >= 3, 'restauration complète');
$ta = nouveauSolo('c@solo.fr'); donnees(appel($ta, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => '2027-03-01']]), 'rot c'); donnees(appel($ta, 'soloJourSave', [['du' => '2027-03-02', 'statut' => 'ABS']]), 'jour c');
donnees(appel($ta, 'soloSupprimer', ['SUPPRIMER']), 'suppression'); verif((int)$pdo->query("SELECT COUNT(*) FROM solo_jours j LEFT JOIN solos s ON s.id = j.solo_id WHERE s.id IS NULL")->fetchColumn() === 0, 'suppression du compte : plus de jours orphelins');
// 6. tâche opportuniste : sans cron, déclenchée par un appel, au plus une fois par demi-heure, sans prétendre que le cron est installé
Props::set('CRON_LAST', ''); $pdo->exec("DELETE FROM props WHERE k = 'AUTO_OPPORTUNISTE'"); $pdo->exec("DELETE FROM props WHERE k = 'CRON_LAST'");
appel($sa, 'soloMoi'); $t1 = Props::get('AUTO_OPPORTUNISTE'); verif($t1 !== null && Props::get('CRON_LAST') === null, 'un appel déclenche la tâche sans marquer le cron comme installé');
Props::set('AUTO_OPPORTUNISTE', (string)(time() - 60)); appel($sa, 'soloMoi'); verif(Props::get('AUTO_OPPORTUNISTE') === (string)(time() - 60) || abs((int)Props::get('AUTO_OPPORTUNISTE') - (time() - 60)) <= 1, 'pas de nouvel essai dans la demi-heure');
Props::set('CRON_LAST', (string)time()); Props::set('AUTO_OPPORTUNISTE', '0'); appel($sa, 'soloMoi'); verif(Props::get('AUTO_OPPORTUNISTE') === '0', 'si cron.php tourne, la tâche opportuniste s\'efface');
echo "Sijil Solo, pointage modifiable : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
