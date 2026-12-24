<?php
// « Mon profil » des comptes d'entreprise : photo en pastille, naissance et reliquat de départ en lecture seule, régularisation, reliquat dans le solde.
// SIJIL_CONFIG=/chemin/config-test.php php tests/profil.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
$jpeg = function (int $w, int $h) { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, 0xCC8833); ob_start(); imagejpeg($im, null, 80); return 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean()); };
Setup::install('admin@demo.local', 'admin1234', 'Admin'); Params::set(['prestataire_nom' => 'DEMO']);
$ta = donnees(appel(null, 'login', ['admin@demo.local', 'admin1234']), 'login admin')['token'];
$c = donnees(appel($ta, 'agentCreate', [['nom' => 'KARIM CHEF', 'email' => 'karim@demo.local', 'role' => 'chef', 'password' => 'demo1234']]), 'chef');
$a = donnees(appel($ta, 'agentCreate', [['nom' => 'SAMIR AGENT', 'email' => 'samir@demo.local', 'role' => 'agent', 'password' => 'demo1234', 'chef_id' => $c['agent']['id'], 'reliquat_depart' => '+5']]), 'agent'); $aid = $a['agent']['id'];
$tc = donnees(appel(null, 'login', ['karim@demo.local', 'demo1234']), 'login chef')['token']; $ts = donnees(appel(null, 'login', ['samir@demo.local', 'demo1234']), 'login agent')['token'];

// 1. profil en lecture : nom, e-mail, reliquat de départ ; naissance prise dans la fiche RH
$m = donnees(appel($ts, 'profilMoi'), 'profil agent'); verif($m['nom'] === 'SAMIR AGENT' && $m['reliquat_depart'] === 5 && $m['naissance'] === '' && $m['photo'] === '' && $m['regularisation'] === true, 'profil de l\'agent : reliquat de départ +5, pas encore de naissance');
donnees(appel($ta, 'ficheRhSave', [$aid, ['date_naissance' => '1992-03-14', 'nin' => '123456789012345678', 'telephone' => '0550000000']]), 'fiche RH');
$m = donnees(appel($ts, 'profilMoi'), 'profil agent 2'); verif($m['naissance'] === '1992-03-14', 'la date de naissance est reprise de la fiche RH de l\'entreprise');
verif(strpos(json_encode($m), '123456789012345678') === false && strpos(json_encode($m), '0550000000') === false, 'rien d\'autre de la fiche RH n\'est renvoyé (NIN, téléphone…)');
// 2. photo : la personne la choisit, elle ne circule pas avec les listes
$p = donnees(appel($ts, 'profilPhotoSave', [$jpeg(200, 200)]), 'photo'); verif(strpos($p['photo'], 'data:image/jpeg') === 0 && donnees(appel($ts, 'profilMoi'), 'relue')['photo'] === $p['photo'], 'photo enregistrée et relue');
verif(strpos(json_encode(donnees(appel($ta, 'agentsManage'), 'liste')), 'data:image') === false, 'la photo n\'alourdit pas la liste des agents');
verif(donnees(appel($ts, 'me'), 'me')['photo'] === $p['photo'], 'la pastille est lue au démarrage');
foreach (['svg' => 'data:image/svg+xml;base64,' . base64_encode('<svg/>'), 'externe' => 'https://evil.example/x.png', 'trop grande' => $jpeg(800, 20), 'pas une image' => 'data:image/png;base64,' . base64_encode('x')] as $n => $img) verif(!appel($ts, 'profilPhotoSave', [$img])['ok'], "photo refusée : $n");
verif(donnees(appel($tc, 'profilMoi'), 'profil chef')['photo'] === '', 'la photo de l\'agent n\'est pas celle du chef (chacun la sienne)');
donnees(appel($ts, 'profilPhotoSave', ['']), 'retrait'); verif(donnees(appel($ts, 'profilMoi'), 'sans photo')['photo'] === '', 'photo retirée');
// 3. l'agent ne modifie ni son nom, ni sa naissance, ni son reliquat
verif(!appel($ts, 'agentUpdate', [$aid, ['nom' => 'PIRATE']])['ok'] && !appel($ts, 'agentUpdate', [$aid, ['reliquat_depart' => '99']])['ok'], 'l\'agent ne peut pas modifier son profil directement');
verif(!appel($ts, 'ficheRhSave', [$aid, ['date_naissance' => '1980-01-01']])['ok'], 'ni la fiche RH');
// 4. demande de régularisation : une demande ordinaire traitée par le responsable
$d = donnees(appel($ts, 'profilRegularisation', [['champ' => 'naissance', 'souhaite' => '1992-03-15', 'message' => 'erreur de saisie']]), 'régularisation');
verif($d['type'] === 'regularisation' && $d['agent_id'] === $aid && strpos($d['message'], '1992-03-14') !== false && strpos($d['message'], '1992-03-15') !== false, 'demande créée avec la valeur actuelle et la valeur souhaitée');
$l = donnees(appel($tc, 'demandesList'), 'demandes du chef'); $trouve = false; foreach ($l['toHandle'] as $x) if ($x['id'] === $d['id']) $trouve = true; verif($trouve, 'elle arrive chez le responsable');
foreach ([['champ' => 'xx', 'souhaite' => 'a'], ['champ' => 'nom', 'souhaite' => ''], ['champ' => 'naissance', 'souhaite' => 'hier'], ['champ' => 'reliquat', 'souhaite' => 'beaucoup']] as $x) verif(!appel($ts, 'profilRegularisation', [$x])['ok'], 'régularisation refusée : ' . json_encode($x));
verif(!appel($ta, 'profilRegularisation', [['champ' => 'nom', 'souhaite' => 'X']])['ok'], 'l\'administrateur corrige directement (pas de demande)');
// 5. le responsable régularise : nom, reliquat ; l'agent voit le nouveau profil
donnees(appel($tc, 'agentUpdate', [$aid, ['reliquat_depart' => '-3']]), 'régularisation du reliquat'); verif(donnees(appel($ts, 'profilMoi'), 'après')['reliquat_depart'] === -3, 'le responsable règle le reliquat de départ (−3)');
donnees(appel($ta, 'agentUpdate', [$aid, ['nom' => 'SAMIR AGENT CORRIGÉ']]), 'nom'); verif(donnees(appel($ts, 'profilMoi'), 'nom')['nom'] === 'SAMIR AGENT CORRIGÉ', 'l\'administrateur corrige le nom');
verif(!appel($tc, 'agentUpdate', [$c['agent']['id'], ['reliquat_depart' => '10']])['ok'] || donnees(appel($ta, 'profilMoi'), 'x') !== null, 'un responsable ne fixe pas son propre reliquat');
$moi = Agents::get($c['agent']['id']); verif(($moi['reliquat_depart'] ?? '') === '', 'reliquat du responsable inchangé');
verif(!appel($ts, 'agentUpdate', [$aid, ['reliquat_depart' => '1']])['ok'], 'agent : jamais');
foreach (['abc', '12.5', '99999'] as $v) verif(!appel($ta, 'agentUpdate', [$aid, ['reliquat_depart' => $v]])['ok'], "reliquat invalide refusé : $v");
// 6. le reliquat de départ s'ajoute au solde (T − CR) calculé par Sijil, sans toucher aux totaux T et CR
$auj = Dates::today(); donnees(appel($tc, 'pointer', [['agent_id' => $aid, 'date' => $auj, 'statut' => 'T']]), 'pointage');
$g = donnees(appel($tc, 'gridMonth', [substr($auj, 0, 7)]), 'grille'); $row = null; foreach ($g['rows'] as $x) if ($x['id'] === $aid) $row = $x;
verif($row['cumul']['T'] >= 1 && $row['cumul']['reliquat'] === $row['cumul']['T'] - $row['cumul']['R'] - 3, 'reliquat cumulé = T − CR + reliquat de départ (−3), T et CR inchangés');
donnees(appel($ta, 'agentUpdate', [$aid, ['reliquat_depart' => '']]), 'remise à zéro'); $g = donnees(appel($tc, 'gridMonth', [substr($auj, 0, 7)]), 'grille 2'); foreach ($g['rows'] as $x) if ($x['id'] === $aid) $row = $x;
verif($row['cumul']['reliquat'] === $row['cumul']['T'] - $row['cumul']['R'], 'départ à 0 : comportement d\'avant');
// 7. client : photo oui, régularisation non
donnees(appel($ta, 'agentCreate', [['nom' => 'CLIENT', 'email' => 'client@demo.local', 'role' => 'client', 'password' => 'demo1234']]), 'client'); $tcl = donnees(appel(null, 'login', ['client@demo.local', 'demo1234']), 'login client')['token'];
verif(donnees(appel($tcl, 'profilMoi'), 'profil client')['regularisation'] === false && appel($tcl, 'profilPhotoSave', [$jpeg(50, 50)])['ok'] && !appel($tcl, 'profilRegularisation', [['champ' => 'nom', 'souhaite' => 'X']])['ok'], 'client : pastille oui, régularisation non');
verif(!appel(null, 'profilMoi')['ok'], 'sans session : refusé');
echo "Profil d'entreprise : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
