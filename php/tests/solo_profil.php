<?php
// Sijil Solo : profil (photo en pastille, date de naissance, prénom) et reliquat de départ.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_profil.php   (la base de TEST est vidée !)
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
$m = donnees(appel($sa, 'soloMoi'), 'moi'); verif($m['photo'] === '' && $m['naissance'] === '', 'profil vide au départ');
$p = donnees(appel($sa, 'soloProfilSave', [['nom' => 'Aïcha', 'naissance' => '1990-' . substr($auj, 5, 5), 'photo' => $jpeg(200, 200)]]), 'profil');
verif($p['nom'] === 'Aïcha' && $p['naissance'] === '1990-' . substr($auj, 5, 5) && strpos($p['photo'], 'data:image/jpeg') === 0, 'prénom, date de naissance et photo enregistrés');
verif(donnees(appel($sa, 'soloMoi'), 'moi après')['photo'] === $p['photo'], 'la photo est relue par « mon profil »');
// la photo n'est jamais renvoyée par les autres appels ni par la session (poids)
verif(!isset(donnees(appel($sa, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $auj]]), 'rotation')['photo']), 'la photo ne circule pas avec les autres appels');
// 2. photo refusée
foreach (['PNG 700 px' => $png(700, 20), 'trop lourde' => $png(400, 400, true), 'pas une image' => 'data:image/png;base64,' . base64_encode('pas une image'), 'SVG' => 'data:image/svg+xml;base64,' . base64_encode('<svg onload="alert(1)"/>'), 'adresse externe' => 'https://evil.example/x.png', 'script' => 'data:text/html;base64,PHNjcmlwdD4='] as $nom => $img) {
    $r = appel($sa, 'soloProfilSave', [['photo' => $img]]); verif(!$r['ok'], "photo refusée : $nom");
}
verif(donnees(appel($sa, 'soloMoi'), 'moi')['photo'] === $p['photo'], 'une photo refusée ne remplace pas l\'ancienne');
// 3. date de naissance
foreach (['demain' => Dates::addDays($auj, 1), 'trop ancienne' => '1800-01-01', 'texte' => 'hier', '30 février' => '1990-02-30'] as $nom => $d) verif(!appel($sa, 'soloProfilSave', [['naissance' => $d]])['ok'], "naissance refusée : $nom");
// 4. anniversaire automatique dans le calendrier, une fois par an
$cal = donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier'); $j = array_column($cal['jours'], null, 'date')[$auj];
verif(count(array_filter($j['evenements'], fn($e) => !empty($e['auto']) && $e['libelle'] === 'Mon anniversaire')) === 1 && $j['evenements'][0]['presence'] === 'travail', 'anniversaire automatique ce jour-là, avec « au travail » ou « à la maison »');
$an2 = (string)((int)substr($auj, 0, 4) + 1) . '-' . substr($auj, 5, 2); $cal2 = donnees(appel($sa, 'soloCalendrier', [$an2]), 'année suivante');
verif(count(array_filter(array_merge(...array_column($cal2['jours'], 'evenements')), fn($e) => !empty($e['auto']))) === 1, 'il revient chaque année');
// 5. retirer la photo ; vider la date
$p = donnees(appel($sa, 'soloProfilSave', [['photo' => '', 'naissance' => '']]), 'retrait'); verif($p['photo'] === '' && $p['naissance'] === '', 'photo retirée et date effacée');
verif(count(array_filter(array_merge(...array_column(donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'cal')['jours'], 'evenements')), fn($e) => !empty($e['auto']))) === 0, 'plus d\'anniversaire automatique');
// 6. isolation
donnees(appel($sa, 'soloProfilSave', [['photo' => $png(40, 40), 'naissance' => '1985-05-05', 'nom' => 'Secret A']]), 'profil A');
$mb = donnees(appel($sb, 'soloMoi'), 'moi B'); verif($mb['photo'] === '' && $mb['naissance'] === '' && $mb['nom'] === '', 'B ne voit ni la photo ni la naissance de A');
$e = donnees(appel($sb, 'soloExport'), 'export B'); verif(strpos(json_encode($e), 'Secret A') === false && $e['profil']['photo'] === '', 'l\'export de B ne contient rien de A');
$e = donnees(appel($sa, 'soloExport'), 'export A'); verif($e['profil']['naissance'] === '1985-05-05' && strpos($e['profil']['photo'], 'data:image/png') === 0, 'l\'export de A contient sa photo et sa naissance');
// 7. reliquat de départ
$r = donnees(appel($sb, 'soloRotationSave', [['rotation' => '14/14', 'statut' => 'T', 'depuis' => '2020-01-01', 'reliquat' => 3]]), 'reliquat');
verif($r['depuis'] === Dates::addDays($auj, -11) && $r['rotation'] === '14/14', 'reliquat 3 sur 14 : début 11 jours plus tôt (la date saisie est ignorée)');
$c = donnees(appel($sb, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier B')['compteur']; verif($c['statut'] === 'T' && $c['restants'] === 3 && $c['jour'] === 12, 'le compteur affiche bien 3 jours restants (jour 12 sur 14)');
$r = donnees(appel($sb, 'soloRotationSave', [['rotation' => '28/28', 'statut' => 'R', 'depuis' => $auj, 'reliquat' => 28]]), 'reliquat plein'); verif($r['depuis'] === $auj, 'reliquat égal à la période : elle commence aujourd\'hui');
foreach ([0, 15, -2, 'abc'] as $x) verif(!appel($sb, 'soloRotationSave', [['rotation' => '14/14', 'statut' => 'T', 'depuis' => $auj, 'reliquat' => $x]])['ok'], "reliquat refusé : " . json_encode($x));
// 8. démonstration : lecture seule
$d = donnees(appel(null, 'soloDemo'), 'démo'); verif(!appel($d['token'], 'soloProfilSave', [['nom' => 'x']])['ok'], 'la démonstration ne modifie pas le profil');
echo "Sijil Solo, profil : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
