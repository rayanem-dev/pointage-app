<?php
// Sijil Solo, étape 7 : démonstration solo (compte fictif partagé, lecture seule, jamais compté ni supprimé).
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_demo.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'création ALPHA');
$auj = Dates::today();

verif(!appel(null, 'soloDemo')['ok'], 'solo fermé : pas de démonstration');
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
$d = donnees(appel(null, 'soloDemo'), 'démo'); $t = $d['token'];
verif($d['user']['demo'] === true && $d['user']['configure'] === true && $d['user']['rotation'] === '14/14', 'la démonstration s\'ouvre sans inscription, rotation 14/14 déjà réglée');
$c = donnees(appel($t, 'soloCalendrier', [substr($auj, 0, 7)]), 'calendrier démo');
verif($c['compteur']['statut'] === 'T' && $c['compteur']['jour'] === 6 && $c['compteur']['restants'] === 9, 'données relatives à la date du jour : au travail depuis 5 jours (jour 6 sur 14, 9 restants)');
$ag = donnees(appel($t, 'soloAgenda'), 'agenda démo'); verif(count($ag['evenements']) === 3 && count($ag['conges']) === 1, 'événements et congé fictifs en place');
// lecture seule
foreach ([['soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $auj]]], ['soloEvenementSave', [['jour' => $auj, 'libelle' => 'x']]], ['soloEvenementDelete', [$ag['evenements'][0]['id']]], ['soloCongeSave', [['du' => $auj, 'au' => $auj]]], ['soloCongeDelete', [$ag['conges'][0]['id']]], ['soloSupprimer', ['SUPPRIMER']]] as [$nom, $args]) {
    $r = appel($t, $nom, $args); verif(!$r['ok'] && $r['code'] === 'DEMO', "démonstration en lecture seule : $nom refusé");
}
verif(count(donnees(appel($t, 'soloAgenda'), 'agenda après')['evenements']) === 3, 'rien n\'a changé');
verif(appel($t, 'soloExport')['ok'], 'l\'export (lecture) reste possible');
// remise à zéro quotidienne : on abîme les données, la réouverture du jour suivant les remet en place
$pdo->exec("DELETE FROM solo_evenements"); $pdo->exec("UPDATE solos SET derniere_connexion = '2000-01-01 00:00:00' WHERE email = '" . SoloEspace::DEMO_EMAIL . "'");
$d2 = donnees(appel(null, 'soloDemo'), 'démo le lendemain'); verif(count(donnees(appel($d2['token'], 'soloAgenda'), 'agenda remis')['evenements']) === 3, 'le jeu d\'essai est remis en place');
// jamais comptée, jamais supprimée, jamais convertie, adresse jamais utilisable
verif(SoloEspace::compteurs()['comptes'] === 0, 'la démonstration n\'est pas comptée');
$pdo->exec("UPDATE solos SET derniere_connexion = '2000-01-01 00:00:00', avert_le = '2000-02-01 00:00:00' WHERE email = '" . SoloEspace::DEMO_EMAIL . "'");
SoloEspace::maintenance(); verif((int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = '" . SoloEspace::DEMO_EMAIL . "'")->fetchColumn() === 1, 'la tâche des comptes dormants ne la supprime jamais');
verif(!appel($te, 'soloConvertir', [['email' => SoloEspace::DEMO_EMAIL, 'code' => 'ZZZ', 'nom' => 'ZZZ']])['ok'], 'elle ne se convertit pas en entreprise');
verif(!appel(null, 'soloLien', [SoloEspace::DEMO_EMAIL])['ok'], 'son adresse ne reçoit pas de lien');
// la session démo n'ouvre rien d'entreprise
$r = appel($t, 'me'); verif(!$r['ok'], 'jeton démo refusé sur un appel d\'entreprise');
// limite d'ouvertures par adresse IP
for ($i = 0; $i < 35; $i++) $r = appel(null, 'soloDemo'); verif(!$r['ok'] && stripos($r['error'], 'Trop') !== false, 'ouvertures de la démonstration limitées (30 par heure et par adresse IP)');
echo "Sijil Solo, étape 7 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
