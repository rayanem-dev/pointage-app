<?php
// Poste « à la demande » (ex. topographe) : effectif = postes (pas de rotation), pas de prévision, quantité = jours pointés ; statistiques du mois.
// SIJIL_CONFIG=/chemin/config-test.php php tests/demande.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
Setup::install('admin@test.local', 'adminpw1', 'Admin');
$a = appel(null, 'login', ['admin@test.local', 'adminpw1', ''])['data']['token'];
$today = Dates::today(); $mois = substr($today, 0, 7);
appel($a, 'setupSave', [['prestataire_nom' => 'P', 'jours_travail' => '28', 'jours_repos' => '28', 'attachement_pointage' => '0']]);
$r = appel($a, 'contratsSave', [['contrats' => [['numero' => 'C1', 'client' => 'CLIENT', 'objet' => 'Objet', 'ref_mois' => $mois, 'ref_attachement' => 1]], 'fonctions' => [
    ['contrat' => 'C1', 'designation' => 'Technicien', 'libelle' => 'Technicien', 'positions' => 2, 'delai' => 540, 'prix_unitaire' => 1000, 'qte_precedente_ref' => 0, 'nature' => 'personne'],
    ['contrat' => 'C1', 'designation' => 'Topographe (à la demande)', 'libelle' => 'Topographe', 'positions' => 1, 'delai' => 540, 'prix_unitaire' => 2000, 'qte_precedente_ref' => 0, 'nature' => 'demande']]]]);
verif($r['ok'], 'contrat enregistré');
$f = []; foreach (Contrats::effectifs()['contrats'][0]['fonctions'] as $x) $f[$x['libelle']] = $x;
verif($f['Technicien']['besoin'] === 4, '2 postes en 28/28 = 4 personnes');
verif($f['Topographe']['besoin'] === 1 && $f['Topographe']['nature'] === 'demande', 'topographe : une seule personne, pas de doublement');
$ag = appel($a, 'agentCreate', [['nom' => 'TOPO UN', 'email' => 'topo@test.local', 'role' => 'agent', 'fonction' => 'Topographe', 'contrat' => 'C1', 'password' => 'topopw12']])['data']['agent'];
appel($a, 'pointer', [['agent_id' => $ag['id'], 'date' => $today, 'statut' => 'T']]);
$g = appel($a, 'gridMonth', [$mois])['data']; $row = null; foreach ($g['rows'] as $x) if ($x['id'] === $ag['id']) $row = $x;
verif($row && $row['demande'] === true && $row['prevision']['etat'] === 'demande', 'poste à la demande reconnu dans la grille');
verif($row && !array_filter($row['days'], fn($d) => $d['prevu'] !== ''), 'aucune prévision de rotation');
$att = appel($a, 'attachementPreview', [$mois, 'C1'])['data']; $l = null; foreach ($att['lines'] as $x) if (strpos($x['designation'], 'Topographe') === 0) $l = $x;
verif($l && (float)$l['mois'] === 1.0, 'quantité du mois = jours pointés');
$t = appel($a, 'tableauBord')['data']; verif(isset($t['mois']) && $t['mois']['T'] >= 1, 'statistiques du mois');
echo "demande : $ok contrôles réussis, $ko échec(s)\n"; exit($ko ? 1 : 0);
