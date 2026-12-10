<?php
// Suppression définitive d'un compte : garde-fous et effacement des données associées.
//   SIJIL_CONFIG=... php tests/suppression.php   (base de TEST ; comptes fictifs créés puis supprimés)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
$log = fn($e, $p) => Rpc::call(null, 'login', [$e, $p])['data']['token'] ?? '';
$ta = $log('admin@demo.local', 'admin1234'); $tchef = $log('karim@demo.local', 'demo1234');
$mail = 'suppr.' . time() . '@test.local';
$c = Rpc::call($ta, 'agentCreate', [['nom' => 'ESSAI SUPPRESSION', 'email' => $mail, 'role' => 'chef', 'password' => 'essai12345']]);
verif($c['ok'], 'création du compte d\'essai' . ($c['ok'] ? '' : ' : ' . $c['error'])); $id = $c['data']['agent']['id'] ?? '';
$pdf = base64_encode('%PDF-1.4');
Rpc::call($ta, 'dossierAdd', [['agent_id' => $id, 'categorie' => 'cv', 'nom' => 'cv.pdf', 'base64' => $pdf]]);
Rpc::call($ta, 'ficheRhSave', [$id, ['telephone' => '0550000000']]);
$fid = DossierAdmin::toutes()[count(DossierAdmin::toutes()) - 1]['file_id'] ?? '';
verif($fid !== '' && Files::bytes($fid) !== null, 'pièce du dossier présente avant suppression');
verif(!Rpc::call($tchef, 'agentDelete', [$id, 'SUPPRIMER'])['ok'], 'un responsable ne supprime pas');
verif(!Rpc::call($ta, 'agentDelete', [$id, 'SUPPRIMER'])['ok'], 'refusé tant que le compte est actif');
Rpc::call($ta, 'agentUpdate', [$id, ['actif' => false]]);
verif(!Rpc::call($ta, 'agentDelete', [$id, 'oui'])['ok'], 'refusé sans la confirmation SUPPRIMER');
$me = Rpc::call($ta, 'me', [])['data']['user']['id']; verif(!Rpc::call($ta, 'agentDelete', [$me, 'SUPPRIMER'])['ok'], 'on ne supprime pas son propre compte');
$r = Rpc::call($ta, 'agentDelete', [$id, 'SUPPRIMER']); verif($r['ok'] && $r['data']['supprime'] === 'ESSAI SUPPRESSION', 'suppression' . ($r['ok'] ? '' : ' : ' . $r['error']));
Store::reset();
verif(Agents::get($id) === null, 'compte effacé');
verif(count(array_filter(DossierAdmin::toutes(), fn($d) => $d['agent_id'] === $id)) === 0 && Files::bytes($fid) === null, 'dossier et fichiers effacés');
verif(count(array_filter(Store::readTable('FichesRH'), fn($d) => $d['agent_id'] === $id)) === 0, 'fiche RH effacée');
verif($log($mail, 'essai12345') === '', 'connexion impossible après suppression');
echo "suppression : $ok OK, $ko échec(s)\n"; exit($ko ? 1 : 0);
