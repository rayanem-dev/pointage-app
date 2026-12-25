<?php
// Sijil Solo : simulation : décalage de la rotation, reliquat de départ, solde.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_sim.php   (la base de TEST est vidée !)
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
$debut = Dates::addDays($auj, -5);   // période de travail de 14 jours commencée il y a 5 jours : aujourd'hui = jour 6, 9 jours restants
donnees(appel($sa, 'soloRotationSave', [['rotation' => '14/14', 'statut' => 'T', 'depuis' => $debut, 'nom' => 'Aïcha']]), 'rotation');
// 1. reliquat de départ et solde (T − CR depuis le début de la rotation)
$cal = donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier'); verif($cal['solde'] === 6 && $cal['compteur']['restants'] === 9 && $cal['compteur']['jour'] === 6 && $cal['compteur']['total'] === 14, 'solde 6 (6 jours de travail), 9 jours restants, jour 6 sur 14');
verif(!appel($sa, 'soloProfilSave', [['reliquat_depart' => '400']])['ok'] && !appel($sa, 'soloProfilSave', [['reliquat_depart' => '1.5']])['ok'], 'reliquat de départ : entier de −365 à 365');
$p = donnees(appel($sa, 'soloProfilSave', [['reliquat_depart' => '-4']]), 'reliquat'); verif($p['reliquat_depart'] === -4, 'reliquat de départ enregistré (négatif possible)');
verif(donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier 2')['solde'] === 2, 'le solde ajoute le reliquat de départ (−4 + 6)');
verif(donnees(appel($sb, 'soloMoi'), 'moi b')['reliquat_depart'] === 0, 'propre à chaque compte');
// 2. données de simulation
$s = donnees(appel($sa, 'soloSimulation'), 'simulation'); verif(strlen($s['grille']) === 370 && strlen($s['grille_normale']) === 370 && $s['debut'] === Dates::addDays($auj, -40) && $s['rotation']['jours_travail'] === 14 && $s['rotation']['reliquat'] === -4 && $s['solde'] === 2, 'données de simulation complètes');
$i = Dates::diffDays($s['debut'], $auj); verif($s['grille'][$i] === 'T' && $s['grille'][$i + 9] === 'R', 'le planning réel : travail aujourd\'hui, repos dans 9 jours');
// 3. décalage d'une semaine : le travail dure 21 jours (7 de plus), puis la rotation repart par le repos
$m = ['debut' => $debut, 'periodes' => [['type' => 'T', 'jours' => 21]], 'reprise' => 'R', 'motif' => 'Raison personnelle'];
$r = donnees(appel($sa, 'soloSimAppliquer', [$m]), 'application'); verif($r['numero'] === 1 && $r['reprise_le'] === Dates::addDays($debut, 21), 'modification n° 1 enregistrée');
$cal = donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier 3'); verif($cal['compteur']['restants'] === 16 && $cal['compteur']['total'] === 21 && $cal['compteur']['prochain']['date'] === Dates::addDays($debut, 21), 'le compteur suit le décalage : 16 jours restants sur 21');
$s2 = donnees(appel($sa, 'soloSimulation'), 'simulation 2'); $g = $s2['grille']; $k = Dates::diffDays($s2['debut'], $debut);
verif(substr($g, $k, 21) === str_repeat('T', 21) && substr($g, $k + 21, 14) === str_repeat('R', 14) && substr($g, $k + 35, 14) === str_repeat('T', 14), 'travail 21 j, repos 14 j, puis la rotation habituelle (14/14) reprend');
verif(substr($s2['grille_normale'], $k + 14, 1) === 'R' && substr($s2['grille_normale'], $k, 14) === str_repeat('T', 14), 'la rotation normale reste celle d\'avant');
verif($s2['solde'] === 2, 'le solde ne change pas : aucun jour futur n\'est encore compté');
verif(count($s2['modifs']) === 1 && $s2['modifs'][0]['motif'] === 'Raison personnelle' && $s2['modifs'][0]['statut'] === 'appliquee', 'historique des modifications');
// 4. validations
foreach ([['debut' => '2020-01-01', 'periodes' => [['type' => 'T', 'jours' => 5]], 'reprise' => 'R'], ['debut' => $debut, 'periodes' => [], 'reprise' => 'R'], ['debut' => $debut, 'periodes' => [['type' => 'X', 'jours' => 5]], 'reprise' => 'R'], ['debut' => $debut, 'periodes' => [['type' => 'T', 'jours' => 500]], 'reprise' => 'R'], ['debut' => $debut, 'periodes' => [['type' => 'T', 'jours' => 5]], 'reprise' => 'T'], ['debut' => Dates::addDays($auj, -60), 'periodes' => [['type' => 'T', 'jours' => 5]], 'reprise' => 'R'], ['debut' => Dates::addDays($auj, 500), 'periodes' => [['type' => 'T', 'jours' => 5]], 'reprise' => 'R']] as $x) verif(!appel($sa, 'soloSimAppliquer', [$x])['ok'], 'refusé : ' . json_encode($x));
// 5. une seconde modification remplace ce qui suit son début ; l'annulation rétablit le planning d'avant (la dernière seulement)
$m2 = ['debut' => Dates::addDays($debut, 35), 'periodes' => [['type' => 'R', 'jours' => 7]], 'reprise' => 'T', 'motif' => 'Congé']; donnees(appel($sa, 'soloSimAppliquer', [$m2]), 'deuxième');
$s3 = donnees(appel($sa, 'soloSimulation'), 'simulation 3'); $k2 = Dates::diffDays($s3['debut'], Dates::addDays($debut, 35)); verif(substr($s3['grille'], $k2, 7) === str_repeat('R', 7) && $s3['grille'][$k2 + 7] === 'T', 'deuxième modification : 7 jours de repos puis travail');
donnees(appel($sa, 'soloSimAnnuler', []), 'annulation'); $s4 = donnees(appel($sa, 'soloSimulation'), 'simulation 4'); verif($s4['grille'] === $s2['grille'], 'annulation : le planning de la modification n° 1 est rétabli à l\'identique');
donnees(appel($sa, 'soloSimAnnuler', []), 'annulation 2'); $s5 = donnees(appel($sa, 'soloSimulation'), 'simulation 5'); verif($s5['grille'] === $s['grille'], 'annulation de la n° 1 : planning d\'origine rétabli à l\'identique');
verif(!appel($sa, 'soloSimAnnuler', [])['ok'], 'plus rien à annuler');
// 6. les jours modifiés à la main avant la modification sont remplacés, ceux d'avant sont conservés
donnees(appel($sa, 'soloJourSave', [['du' => Dates::addDays($auj, -2), 'statut' => 'ABS']]), 'absence passée'); donnees(appel($sa, 'soloJourSave', [['du' => Dates::addDays($auj, 3), 'statut' => 'R']]), 'repos futur');
donnees(appel($sa, 'soloSimAppliquer', [['debut' => Dates::addDays($auj, 1), 'periodes' => [['type' => 'T', 'jours' => 3]], 'reprise' => 'R']]), 'depuis demain');
$cal = donnees(appel($sa, 'soloCalendrier', [substr($auj, 0, 7)]), 'cal 6'); $par = []; foreach ($cal['jours'] as $x) $par[$x['date']] = $x;
verif(isset($par[Dates::addDays($auj, -2)]) ? $par[Dates::addDays($auj, -2)]['statut'] === 'ABS' : true, 'l\'absence d\'avant la modification est conservée');
verif((int)$pdo->query("SELECT COUNT(*) FROM solo_jours j JOIN solos s ON s.id = j.solo_id WHERE s.email = 'a@solo.fr' AND j.jour = '" . Dates::addDays($auj, 3) . "'")->fetchColumn() === 0, 'le repos saisi à la main APRÈS le début est remplacé par la modification');
donnees(appel($sa, 'soloSimAnnuler', []), 'annulation 3'); verif((int)$pdo->query("SELECT COUNT(*) FROM solo_jours j JOIN solos s ON s.id = j.solo_id WHERE s.email = 'a@solo.fr' AND j.jour = '" . Dates::addDays($auj, 3) . "'")->fetchColumn() === 1, 'annulation : le repos saisi à la main revient');
// 7. une nouvelle rotation de départ efface les décalages
donnees(appel($sa, 'soloSimAppliquer', [['debut' => Dates::addDays($auj, 1), 'periodes' => [['type' => 'T', 'jours' => 3]], 'reprise' => 'R']]), 'avant reset'); verif((int)$pdo->query("SELECT COUNT(*) FROM solo_segments")->fetchColumn() === 1, 'un décalage enregistré');
donnees(appel($sa, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $auj]]), 'nouvelle rotation'); verif((int)$pdo->query("SELECT COUNT(*) FROM solo_segments")->fetchColumn() === 0, 'nouvelle rotation : décalages effacés');
// 7 bis. fiche d'identité pour les documents : nom, matricule, fonction, ville, en-tête de l'organisme (4 lignes au plus), libellés des signatures
$pf = donnees(appel($sa, 'soloProfilSave', [['nom_famille' => 'Exemple', 'matricule' => '12345X', 'fonction' => 'Technicien', 'ville' => 'Alger', 'entete' => "Direction A\n\n  Division B  \nService C\nLigne 4\nLigne 5", 'sign_decision' => 'DECISION DU CHEF', 'sign_avis' => 'AVIS DU CHEF']]), 'identité');
verif($pf['nom_famille'] === 'Exemple' && $pf['matricule'] === '12345X' && $pf['fonction'] === 'Technicien' && $pf['ville'] === 'Alger' && $pf['sign_decision'] === 'DECISION DU CHEF', 'identité enregistrée');
verif($pf['entete'] === "Direction A\nDivision B\nService C\nLigne 4", 'en-tête : lignes vides ignorées, 4 lignes au plus');
verif(donnees(appel($sb, 'soloMoi'), 'moi b')['matricule'] === '', 'propre à chaque compte');
donnees(appel($sa, 'soloProfilSave', [['matricule' => '', 'entete' => '']]), 'vidé'); $pv = donnees(appel($sa, 'soloMoi'), 'moi vidé'); verif($pv['matricule'] === '' && $pv['entete'] === '', 'champs vidables (le document reste vierge)');
// 8. isolation, démonstration, suppression
donnees(appel($sb, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $auj]]), 'rot b'); verif(!appel($sb, 'soloSimAnnuler', [])['ok'], 'b ne peut pas annuler les modifications de a');
$dm = donnees(appel(null, 'soloDemo'), 'démo')['token']; verif(!appel($dm, 'soloSimAppliquer', [['debut' => $auj, 'periodes' => [['type' => 'T', 'jours' => 3]], 'reprise' => 'R']])['ok'], 'démonstration : refusé');
donnees(appel($sb, 'soloSimAppliquer', [['debut' => $auj, 'periodes' => [['type' => 'T', 'jours' => 3]], 'reprise' => 'R']]), 'b modifie'); donnees(appel($sb, 'soloSupprimer', ['SUPPRIMER']), 'suppression b');
verif((int)$pdo->query("SELECT COUNT(*) FROM solo_segments s LEFT JOIN solos o ON o.id = s.solo_id WHERE o.id IS NULL")->fetchColumn() === 0 && (int)$pdo->query("SELECT COUNT(*) FROM solo_modifs s LEFT JOIN solos o ON o.id = s.solo_id WHERE o.id IS NULL")->fetchColumn() === 0, 'suppression du compte : plus de décalage ni d\'historique orphelin');
echo "Sijil Solo, simulation : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
