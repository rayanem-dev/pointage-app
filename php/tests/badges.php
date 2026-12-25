<?php
// Badges du personnel : droits (administrateur, responsable avec la case par défaut cochée, agent, client), personnes visibles, photos, réglages, historique des numéros.
// SIJIL_CONFIG=/chemin/config-test.php php tests/badges.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
$jpeg = function () { $im = imagecreatetruecolor(100, 120); imagefill($im, 0, 0, 0x336699); ob_start(); imagejpeg($im, null, 80); return 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean()); };
Setup::install('admin@demo.local', 'admin1234', 'Admin'); Params::set(['prestataire_nom' => 'MA SOCIETE']);
$ta = donnees(appel(null, 'login', ['admin@demo.local', 'admin1234']), 'login admin')['token'];
$c1 = donnees(appel($ta, 'agentCreate', [['nom' => 'KARIM CHEF', 'email' => 'karim@demo.local', 'role' => 'chef', 'password' => 'demo1234', 'portee' => 'equipe']]), 'chef 1')['agent'];
$c2 = donnees(appel($ta, 'agentCreate', [['nom' => 'LYES AUTRE', 'email' => 'lyes@demo.local', 'role' => 'chef', 'password' => 'demo1234', 'portee' => 'equipe']]), 'chef 2')['agent'];
$a1 = donnees(appel($ta, 'agentCreate', [['nom' => 'SAMIR Agent', 'email' => 'samir@demo.local', 'role' => 'agent', 'password' => 'demo1234', 'chef_id' => $c1['id'], 'fonction' => 'Soudeur', 'contrat' => 'C1']]), 'agent 1')['agent'];
$a2 = donnees(appel($ta, 'agentCreate', [['nom' => 'NADIR Agent', 'email' => 'nadir@demo.local', 'role' => 'agent', 'password' => 'demo1234', 'chef_id' => $c2['id']]]), 'agent 2')['agent'];
donnees(appel($ta, 'agentCreate', [['nom' => 'CLIENT X', 'email' => 'client@demo.local', 'role' => 'client', 'password' => 'demo1234']]), 'client');
$tc1 = donnees(appel(null, 'login', ['karim@demo.local', 'demo1234']), 'login chef 1')['token']; $tc2 = donnees(appel(null, 'login', ['lyes@demo.local', 'demo1234']), 'login chef 2')['token'];
$ts = donnees(appel(null, 'login', ['samir@demo.local', 'demo1234']), 'login agent')['token']; $tcl = donnees(appel(null, 'login', ['client@demo.local', 'demo1234']), 'login client')['token'];
// 1. la case « Badges » est cochée par défaut pour un responsable
verif($c1['acces_badges'] === '1', 'responsable créé : droit aux badges accordé par défaut');
$d = donnees(appel($ta, 'badgesDonnees'), 'données admin'); $ids = array_column($d['agents'], 'id');
verif(in_array($a1['id'], $ids, true) && in_array($a2['id'], $ids, true) && in_array($c1['id'], $ids, true) && !in_array('client', array_column($d['agents'], 'role'), true) && count($ids) === 4, 'administrateur : toutes les personnes (responsables et agents), sans le compte client ni le compte du propriétaire');
verif($d['entreprise'] === 'MA SOCIETE' && $d['reglages']['base'] === 'MA SOCIETE' && $d['peutReglages'] === true && $d['annee'] === (int)substr(Dates::today(), 0, 4), 'entreprise reprise des paramètres');
$e = donnees(appel($tc1, 'badgesDonnees'), 'données chef 1'); $eid = array_column($e['agents'], 'id'); verif(in_array($a1['id'], $eid, true) && !in_array($a2['id'], $eid, true) && $e['peutReglages'] === false, 'responsable : son équipe seulement, sans les réglages');
verif(!appel($ts, 'badgesDonnees')['ok'] && !appel($tcl, 'badgesDonnees')['ok'] && !appel(null, 'badgesDonnees')['ok'], 'agent, client et visiteur : refusés');
// 2. l'administrateur peut retirer le droit, puis le rendre
donnees(appel($ta, 'agentUpdate', [$c1['id'], ['acces_badges' => '0']]), 'retrait'); verif(!appel($tc1, 'badgesDonnees')['ok'], 'droit retiré : refusé');
donnees(appel($ta, 'agentUpdate', [$c1['id'], ['acces_badges' => '1']]), 'rétablissement'); verif(appel($tc1, 'badgesDonnees')['ok'], 'droit rétabli');
$pdo = Store::pdo(); $pdo->prepare('UPDATE ' . Store::t('Agents') . " SET acces_badges = '' WHERE id = ?")->execute([$c2['id']]); verif(appel($tc2, 'badgesDonnees')['ok'], 'colonne vide (compte ancien) : accordé par défaut');
// 3. photos : seulement celles du profil, seulement pour les personnes visibles
donnees(appel($ts, 'profilPhotoSave', [$jpeg()]), 'photo samir');
$ph = donnees(appel($tc1, 'badgesPhotos', [[$a1['id'], $a2['id'], $c1['id']]]), 'photos'); verif(isset($ph[$a1['id']]) && !isset($ph[$a2['id']]) && !isset($ph[$c1['id']]), 'photo de Samir ; rien pour une personne hors équipe ou sans photo');
verif(donnees(appel($ta, 'badgesDonnees'), 'x')['agents'][array_search($a1['id'], $ids, true)]['photo'] === true && strpos(json_encode($d), 'data:image') === false, 'la liste dit qui a une photo sans la transporter');
// 4. réglages : administrateur seulement
$r = donnees(appel($ta, 'badgesReglagesSave', [['titre' => 'BADGE VISITEUR', 'base' => 'SITE NORD', 'structure' => 'PROD', 'couleur' => '#aa3300', 'qr' => false, 'photo' => true, 'decalage' => ['x' => 0.5, 'y' => -0.3], 'decalageVerso' => ['x' => 99, 'y' => 0]]]), 'réglages');
verif($r['titre'] === 'BADGE VISITEUR' && $r['couleur'] === '#aa3300' && $r['qr'] === false && $r['decalage']['x'] === 0.5 && $r['decalageVerso']['x'] === 10.0, 'réglages enregistrés (calage borné à ±10 mm)');
verif(donnees(appel($tc1, 'badgesDonnees'), 'chef relit')['reglages']['base'] === 'SITE NORD' && !appel($tc1, 'badgesReglagesSave', [['titre' => 'X']])['ok'], 'le responsable lit les réglages mais ne les change pas');
donnees(appel($ta, 'badgesReglagesSave', [['couleur' => 'rouge; background:url(x)']]), 'couleur invalide'); verif(donnees(appel($ta, 'badgesDonnees'), 'couleur')['reglages']['couleur'] === '#16598D', 'couleur invalide : remplacée');
// 5. historique : numéros gardés, jamais écrasés, seulement pour les personnes visibles
$an = (int)substr(Dates::today(), 0, 4);
$it = fn($a, $n, $nom) => ['agent_id' => $a['id'], 'n' => $n, 'annee' => $an, 'ref' => "SITE-BADGE N° 0$n/$an", 'nom' => $nom, 'prenom' => 'X', 'fonction' => 'F', 'entreprise' => 'MA SOCIETE', 'structure' => 'PROD', 'contrat' => 'C1'];
verif(donnees(appel($tc1, 'badgesHistorise', [[$it($a1, 1, 'SAMIR'), $it($a2, 2, 'NADIR')]]), 'historise chef')['enregistres'] === 1, 'le responsable ne retient que son équipe (Nadir ignoré)');
verif(donnees(appel($ta, 'badgesHistorise', [[$it($a2, 1, 'NADIR'), $it($a2, 2, 'NADIR')]]), 'historise admin')['enregistres'] === 1, 'un numéro déjà pris cette année n\'est pas écrasé');
$h = donnees(appel($ta, 'badgesDonnees'), 'histo')['histo']; verif(count($h) === 2 && $h[0]['imprime_par'] === 'Admin' || $h[0]['imprime_par'] === 'KARIM CHEF', 'historique : 2 numéros, imprimé par');
verif(donnees(appel($ta, 'badgesHistorise', [[['agent_id' => $a1['id'], 'n' => 5, 'annee' => 1999, 'nom' => 'X']]]), 'ancienne année')['enregistres'] === 0, 'année inventée : refusée');
// 6. démonstration : lecture seule pour les réglages et l'historique
verif(Demo::blocked('badgesReglagesSave') && Demo::blocked('badgesHistorise') && !Demo::blocked('badgesDonnees'), 'démonstration : on prépare et on imprime, on n\'enregistre rien');
echo "Badges : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
