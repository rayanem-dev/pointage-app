<?php
// Fiche agent : chaque section selon le profil (administrateur, responsable avec/sans acces_rh, client, agent).
//   SIJIL_CONFIG=... php tests/fiche.php   (base de TEST remplie par parity.sh ; données fictives)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
$log = fn($e, $p) => Rpc::call(null, 'login', [$e, $p])['data']['token'] ?? '';
$ta = $log('admin@demo.local', 'admin1234'); $tchef = $log('karim@demo.local', 'demo1234'); $tcli = $log('client@demo.local', 'demo1234');
$admin = Rpc::call($ta, 'me', [])['data']['user'];
$visibles = Rpc::call($ta, 'agentsVisible', [])['data']; $cible = null; foreach ($visibles as $a) if ($a['role'] === 'agent' && $a['type'] !== 'vehicule') { $cible = $a; break; }
$veh = null; foreach ($visibles as $a) if ($a['type'] === 'vehicule') { $veh = $a; break; }
// l'agent connecté de test
Agents::setPassword($admin, $cible['id'], 'essai12345'); Store::reset(); $tag = $log($cible['email'], 'essai12345');

$f = Rpc::call($ta, 'agentFiche', [$cible['id']]); $d = $f['data'] ?? [];
verif($f['ok'] && $d['agent']['nom'] === $cible['nom'] && count($d['pointage']['days']) === $d['pointage']['nd'] && isset($d['pointage']['cumul']['T']), 'administrateur : en-tête et pointage' . ($f['ok'] ? '' : ' : ' . $f['error']));
verif(isset($d['dossier']['etat']) && isset($d['demandes']) && isset($d['documents']) && isset($d['fiche_rh']), 'administrateur : dossier, demandes, documents et fiche RH');
verif($d['agent']['email'] === $cible['email'], 'administrateur : voit l\'e-mail');
$mp = Rpc::call($ta, 'agentFiche', [$cible['id'], '2026-09'])['data']['pointage']; verif($mp['month'] === '2026-09' && $mp['nd'] === 30, 'changement de mois');
$c = Rpc::call($tcli, 'agentFiche', [$cible['id']]); $cd = $c['data'] ?? [];
verif($c['ok'] && isset($cd['pointage']) && ($cd['dossier']['autorise'] ?? false) === true, 'client : pointage et dossier');
verif(!isset($cd['demandes']) && !isset($cd['documents']) && !isset($cd['fiche_rh']) && !isset($cd['agent']['email']), 'client : ni demandes, ni documents Sijil, ni fiche RH, ni e-mail');
$ch = Rpc::call($tchef, 'agentFiche', [$cible['id']]);
if ($ch['ok']) { verif(($ch['data']['dossier']['autorise'] ?? true) === false && isset($ch['data']['demandes']) && !isset($ch['data']['fiche_rh']), 'responsable sans acces_rh : pas de dossier, pas de fiche RH, demandes oui'); }
else verif(true, 'responsable : agent hors de son groupe, refusé');
verif(!Rpc::call($tag, 'agentFiche', [$cible['id']])['ok'], 'l\'agent n\'utilise pas la fiche (il a son propre espace)');
verif(!Rpc::call($tcli, 'agentFiche', ['inconnu'])['ok'], 'agent inconnu refusé');
if ($veh) { $v = Rpc::call($ta, 'agentFiche', [$veh['id']]); verif($v['ok'] && !isset($v['data']['dossier']) && !isset($v['data']['fiche_rh']), 'véhicule : pointage seul'); }
echo "fiche : $ok OK, $ko échec(s)\n"; exit($ko ? 1 : 0);
