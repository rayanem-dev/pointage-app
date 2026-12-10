<?php
// Dossier administratif de l'agent : droits (agent / prestataire / responsable avec ou sans acces_rh / client), dépôt, expiration, journal.
//   SIJIL_CONFIG=... php tests/dossier.php   (base de TEST remplie par parity.sh ; données fictives ; nettoie ses pièces)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
$log = fn($e, $p) => Rpc::call(null, 'login', [$e, $p])['data']['token'] ?? '';
$ta = $log('admin@demo.local', 'admin1234'); $tchef = $log('karim@demo.local', 'demo1234'); $tcli = $log('client@demo.local', 'demo1234');
$contrat = Rpc::call($tcli, 'me', [])['data']['user']['contrat'];
// deux agents actifs du contrat du client, mot de passe d'essai réinitialisé (base de test)
$admin = Rpc::call($ta, 'me', [])['data']['user']; $ids = [];
foreach (Agents::list() as $x) if ($x['role'] === 'agent' && $x['actif'] === '1' && $x['type'] !== 'vehicule' && $x['contrat'] === $contrat && count($ids) < 2) { Agents::setPassword($admin, $x['id'], 'essai12345'); $ids[] = $x['id']; }
[$idAg, $idAutre] = $ids + [null, null]; Store::reset();
$tag = $log(Agents::get($idAg)['email'], 'essai12345');
verif($ta !== '' && $tchef !== '' && $tcli !== '' && $tag !== '' && $idAg && $idAutre, 'connexions et agents d\'essai');
$moi = Rpc::call($tag, 'me', [])['data']['user']; $autre = Agents::get($idAutre);
$pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"; $b64 = base64_encode($pdf);
$add = fn($t, $ag, $cat, $extra = []) => Rpc::call($t, 'dossierAdd', [array_merge(['agent_id' => $ag, 'categorie' => $cat, 'nom' => 'scan.pdf', 'base64' => $b64], $extra)]);

// écriture : administrateur seulement (et responsable avec acces_rh)
$r = $add($ta, $idAg, 'identite', ['expire_le' => gmdate('Y-m-d', time() + 10 * 86400)]); verif($r['ok'] && $r['data']['bientot'] === true && !isset($r['data']['file_id']), 'ajout par l\'administrateur' . ($r['ok'] ? '' : ' : ' . $r['error']));
$idPiece = $r['data']['id'] ?? '';
// dépôt par l'agent : à vérifier, ne compte pas, validation puis refus
$dep = Rpc::call($tag, 'dossierAdd', [['agent_id' => $idAutre, 'categorie' => 'cv', 'nom' => 'cv.pdf', 'base64' => $b64]]);
verif($dep['ok'] && $dep['data']['statut'] === 'a_verifier', 'l\'agent dépose une pièce « à vérifier »' . ($dep['ok'] ? '' : ' : ' . $dep['error']));
verif(($dep['data']['agent_id'] ?? '') === $idAg, 'le dépôt va toujours dans le dossier de l\'agent connecté (agent_id ignoré)');
$idDep = $dep['data']['id'] ?? '';
$l0 = Rpc::call($tag, 'dossierList', [])['data']; verif(in_array('cv', $l0['etat']['manque'], true) && $l0['etat']['a_verifier'] === 1 && $l0['peut_deposer'] === true, 'une pièce à vérifier ne compte pas dans la complétude');
verif(!Rpc::call($tag, 'dossierDecider', [$idDep, 'valide'])['ok'], 'l\'agent ne valide pas lui-même');
verif(!Rpc::call($ta, 'dossierDecider', [$idDep, 'refuse', ''])['ok'], 'refus sans motif refusé');
$rf = Rpc::call($ta, 'dossierDecider', [$idDep, 'refuse', 'Scan illisible']); verif($rf['ok'] && $rf['data']['statut'] === 'refuse' && $rf['data']['motif'] === 'Scan illisible', 'refus avec motif');
verif(Rpc::call($ta, 'tableauBord', [])['data']['dossiers'] === 0, 'tableau de bord : plus de pièce à valider');
$dep2 = Rpc::call($tag, 'dossierAdd', [['categorie' => 'cv', 'nom' => 'cv2.pdf', 'base64' => $b64]]); $id2 = $dep2['data']['id'] ?? '';
verif(Rpc::call($ta, 'tableauBord', [])['data']['dossiers'] === 1, 'tableau de bord : 1 pièce à valider');
verif(Rpc::call($ta, 'dossierDecider', [$id2, 'valide'])['ok'] && !in_array('cv', Rpc::call($tag, 'dossierList', [])['data']['etat']['manque'], true), 'pièce validée : elle compte');
verif(!Rpc::call($tag, 'dossierDelete', [$id2])['ok'], 'l\'agent ne retire pas une pièce validée');
$id3 = Rpc::call($tag, 'dossierAdd', [['categorie' => 'photo', 'nom' => 'p.jpg', 'base64' => $b64]])['data']['id'] ?? ''; verif(Rpc::call($tag, 'dossierDelete', [$id3])['ok'], 'l\'agent retire son dépôt non validé');
$adm = Rpc::call($ta, 'dossierList', [$idAg])['data']['pieces']; $pAdmin = null; foreach ($adm as $x) if ($x['categorie'] === 'identite') $pAdmin = $x;
verif($pAdmin && $pAdmin['statut'] === 'valide' && !Rpc::call($tag, 'dossierDelete', [$pAdmin['id']])['ok'], 'les pièces de l\'administrateur sont protégées');
verif(!Rpc::call($tcli, 'dossierAdd', [['agent_id' => $idAg, 'categorie' => 'cv', 'nom' => 'x.pdf', 'base64' => $b64]])['ok'], 'client ne peut pas déposer');
verif(!$add($tcli, $idAg, 'naissance')['ok'], 'client ne peut pas écrire');
verif(!$add($tchef, $idAg, 'naissance')['ok'], 'responsable sans acces_rh ne peut pas écrire');
verif(!$add($ta, $idAg, 'inconnue')['ok'], 'catégorie invalide refusée');
verif(!Rpc::call($ta, 'dossierAdd', [['agent_id' => $idAg, 'categorie' => 'autre', 'nom' => 'virus.exe', 'base64' => $b64]])['ok'], 'format refusé');
verif(!$add($ta, $idAg, 'identite', ['expire_le' => 'pas-une-date'])['ok'], 'date invalide refusée');
$r2 = $add($ta, $idAg, 'naissance', ['expire_le' => '2020-01-01']); verif($r2['ok'] && $r2['data']['expire_le'] === '', 'pas d\'expiration pour une catégorie sans échéance');

// lecture
$l = Rpc::call($tag, 'dossierList', []); verif($l['ok'] && count($l['data']['pieces']) >= 2 && $l['data']['peut_ecrire'] === false && in_array('photo', $l['data']['etat']['manque'], true), 'l\'agent lit son dossier (lecture seule, pièces manquantes)');
if ($autre) {
    verif(!Rpc::call($tag, 'dossierList', [$autre['id']])['ok'], 'agent refusé sur le dossier d\'un autre');
    $add($ta, $autre['id'], 'bancaire');
    $p = Rpc::call($ta, 'dossierList', [$autre['id']])['data']['pieces'][0]['id'] ?? '';
    verif(!Rpc::call($tag, 'dossierDownload', [$p])['ok'], 'agent ne télécharge pas la pièce d\'un autre');
}
verif(!Rpc::call($tag, 'dossierResume', [])['ok'], 'vue d\'ensemble refusée à l\'agent');
verif(!Rpc::call($tag, 'dossierJournal', [])['ok'] && !Rpc::call($tcli, 'dossierJournal', [])['ok'], 'journal réservé à l\'administrateur');
$cl = Rpc::call($tcli, 'dossierResume', []); verif($cl['ok'] && count($cl['data']['agents']) >= 1, 'le client voit la vue d\'ensemble');
$vu = null; foreach ($cl['data']['agents'] as $x) if ($x['id'] === $idAg) $vu = $x; 
if ($vu) { $dl = Rpc::call($tcli, 'dossierDownload', [$idPiece]); verif($dl['ok'] && base64_decode($dl['data']['base64']) === $pdf, 'le client télécharge une pièce de son contrat'); verif(!Rpc::call($tcli, 'dossierDelete', [$idPiece])['ok'], 'le client ne supprime pas'); }
verif(!Rpc::call($tchef, 'dossierResume', [])['ok'] && !Rpc::call($tchef, 'dossierList', [$idAg])['ok'], 'responsable sans acces_rh : aucun accès aux dossiers');

// responsable avec acces_rh
$chef = null; foreach (Agents::list() as $x) if ($x['email'] === 'karim@demo.local') $chef = $x;
Rpc::call($ta, 'agentUpdate', [$chef['id'], ['acces_rh' => true]]); Store::reset();
$tchef = $log('karim@demo.local', 'demo1234');
$rs = Rpc::call($tchef, 'dossierResume', []); verif($rs['ok'], 'responsable avec acces_rh : vue d\'ensemble');
Rpc::call($ta, 'agentUpdate', [$chef['id'], ['acces_rh' => false]]); Store::reset();
verif(!Rpc::call($log('karim@demo.local', 'demo1234'), 'dossierResume', [])['ok'], 'acces_rh retiré : accès retiré');

// téléchargement, modification, journal, suppression
$dl = Rpc::call($ta, 'dossierDownload', [$idPiece]); verif($dl['ok'] && base64_decode($dl['data']['base64']) === $pdf, 'téléchargement par l\'administrateur');
$u = Rpc::call($ta, 'dossierUpdate', [$idPiece, ['expire_le' => '2020-01-01', 'libelle' => 'CNI']]); verif($u['ok'] && $u['data']['expiree'] === true && $u['data']['libelle'] === 'CNI', 'modification et expiration');
$j = Rpc::call($ta, 'dossierJournal', []); verif($j['ok'] && count($j['data']) >= 3 && in_array('consultation', array_column($j['data'], 'action'), true), 'journal des accès');
verif(!in_array('consultation', array_column(array_filter($j['data'], fn($x) => $x['par'] === $moi['nom']), 'action'), true), 'consultation par l\'agent lui-même non journalisée');
foreach (DossierAdmin::toutes() as $d) Rpc::call($ta, 'dossierDelete', [$d['id']]);
verif(count(DossierAdmin::toutes()) === 0, 'suppression de toutes les pièces');
echo "dossier : $ok OK, $ko échec(s)\n"; exit($ko ? 1 : 0);
