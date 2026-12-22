<?php
// Sijil Solo, étape 3 : espace solo (rotation, calendrier, congés, événements) et ISOLATION solo / entreprise.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_espace.php   (la base de TEST est vidée !)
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
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
$auj = Dates::today(); $mois = substr($auj, 0, 7);

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'création ALPHA');
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];
donnees(appel($ta, 'agentCreate', [['nom' => 'AGENT UN', 'email' => 'agent@alpha.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'agent'); Tenants::useSans();
$tagent = donnees(appel(null, 'login', ['agent@alpha.fr', 'essai12345', 'ALPHA']), 'login agent')['token'];

// 1. ouverture : le lien confirmé ouvre une session solo
$sa = nouveauSolo('a@solo.fr'); $sb = nouveauSolo('b@solo.fr');
verif($sa !== '' && $sb !== '' && $sa !== $sb, 'deux comptes solo ouverts par lien');
$ma = donnees(appel($sa, 'soloMoi'), 'soloMoi A'); verif($ma['role'] === 'solo' && $ma['email'] === 'a@solo.fr' && $ma['configure'] === false, 'profil solo, rotation pas encore réglée');
verif(!array_key_exists('password_hash', $ma) && !array_key_exists('salt', $ma), 'aucun secret dans le profil');
$sa2 = nouveauSolo('a@solo.fr'); verif(donnees(appel($sa2, 'soloMoi'), 'même compte, autre appareil')['id'] === $ma['id'], 'même adresse : même compte (pas de doublon)');

// 2. rotation et compteur
verif(!appel($sa, 'soloRotationSave', [['rotation' => '0/4', 'statut' => 'T', 'depuis' => $auj]])['ok'] && !appel($sa, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'X', 'depuis' => $auj]])['ok'] && !appel($sa, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => 'demain']])['ok'], 'rotation, statut ou date invalides refusés');
$hier = Dates::addDays($auj, -1);
donnees(appel($sa, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $hier, 'nom' => 'Aïcha', 'langue' => 'ar']]), 'rotation A');
$c = donnees(appel($sa, 'soloCalendrier', [$mois]), 'calendrier A')['compteur'];
verif($c['statut'] === 'T' && $c['jour'] === 2 && $c['total'] === 4 && $c['restants'] === 3 && $c['prochain']['statut'] === 'R' && $c['prochain']['date'] === Dates::addDays($auj, 3), 'compteur : jour 2 sur 4, 3 jours restants, repos dans 3 jours');
donnees(appel($sb, 'soloRotationSave', [['rotation' => '14/14', 'statut' => 'R', 'depuis' => $auj]]), 'rotation B');
$cb = donnees(appel($sb, 'soloCalendrier', [$mois]), 'calendrier B')['compteur']; verif($cb['statut'] === 'R' && $cb['jour'] === 1 && $cb['restants'] === 14 && $cb['prochain']['statut'] === 'T', 'départ en repos 14/14 : 14 jours restants');
$j = donnees(appel($sa, 'soloCalendrier', [$mois]), 'jours A')['jours'];
$statuts = array_column($j, 'statut', 'date'); verif($statuts[$auj] === 'T' && $statuts[Dates::addDays($auj, 3)] === 'R' || substr(Dates::addDays($auj, 3), 0, 7) !== $mois, 'le calendrier suit la rotation');
// avant la date de début, la rotation se prolonge vers le passé (cycle de 8 jours)
$av = Dates::addDays($hier, -1); verif(SoloEspace::statutLe(['rotation' => '4/4', 'depuis' => $hier, 'statut' => 'T'], $av) === 'R', 'le jour précédent le début d\'une période de travail est un repos');
verif(SoloEspace::statutLe(['rotation' => '4/4', 'depuis' => $hier, 'statut' => 'T'], Dates::addDays($hier, 4)) === 'R' && SoloEspace::statutLe(['rotation' => '4/4', 'depuis' => $hier, 'statut' => 'T'], Dates::addDays($hier, 8)) === 'T', '4 jours de travail, 4 de repos, puis le travail reprend');
verif(donnees(appel($sa, 'soloMoi'), 'profil A')['langue'] === 'ar' && donnees(appel($sa, 'soloMoi'), 'profil A')['nom'] === 'Aïcha', 'nom et langue enregistrés');

// 3. jours fériés, événements, congés
$nov = donnees(appel($sa, 'soloCalendrier', ['2026-11']), 'novembre'); $d1 = array_values(array_filter($nov['jours'], fn($x) => $x['date'] === '2026-11-01'))[0];
verif($d1['ferie'] !== [], 'le 1er novembre est un jour férié');
$ev = donnees(appel($sa, 'soloEvenementSave', [['jour' => $auj, 'libelle' => 'Dîner chez Samir', 'type' => 'autre']]), 'événement'); verif($ev['id'] !== '', 'événement créé');
$an = donnees(appel($sa, 'soloEvenementSave', [['jour' => '2010-' . substr($auj, 5, 5), 'libelle' => 'Anniversaire', 'type' => 'anniversaire', 'annuel' => '1']]), 'anniversaire annuel');
$jj = array_column(donnees(appel($sa, 'soloCalendrier', [$mois]), 'calendrier')['jours'], null, 'date');
verif(count($jj[$auj]['evenements']) === 2 && $jj[$auj]['evenements'][0]['presence'] === 'travail', 'l\'événement du jour indique « au travail » (rotation) et l\'anniversaire annuel revient chaque année');
$repos = Dates::addDays($auj, 4); donnees(appel($sa, 'soloEvenementSave', [['jour' => $repos, 'libelle' => 'Aïd', 'type' => 'fete']]), 'événement en repos');
$cg = donnees(appel($sa, 'soloCongeSave', [['du' => $auj, 'au' => Dates::addDays($auj, 2), 'libelle' => 'Congé']]), 'congé');
$jj = array_column(donnees(appel($sa, 'soloCalendrier', [$mois]), 'calendrier')['jours'], null, 'date');
verif($jj[$auj]['conge'] === true && $jj[$auj]['evenements'][0]['presence'] === 'conge', 'un jour de congé est signalé (et l\'événement aussi)');
if (substr($repos, 0, 7) === $mois) verif(array_values(array_filter($jj[$repos]['evenements'], fn($x) => $x['libelle'] === 'Aïd'))[0]['presence'] === 'maison', 'l\'événement un jour de repos indique « à la maison »');
verif(!appel($sa, 'soloCongeSave', [['du' => $auj, 'au' => Dates::addDays($auj, -1)]])['ok'] && !appel($sa, 'soloCongeSave', [['du' => $auj, 'au' => Dates::addDays($auj, 200)]])['ok'], 'congé à l\'envers ou trop long refusé');
verif(!appel($sa, 'soloEvenementSave', [['jour' => 'x', 'libelle' => 'y']])['ok'] && !appel($sa, 'soloEvenementSave', [['jour' => $auj, 'libelle' => '']])['ok'], 'événement sans date valide ou sans intitulé refusé');

// 4. ISOLATION entre deux comptes solo
$ag = donnees(appel($sb, 'soloAgenda'), 'agenda B'); verif($ag['evenements'] === [] && $ag['conges'] === [], 'B ne voit rien de A');
verif(!appel($sb, 'soloEvenementSave', [['id' => $ev['id'], 'jour' => $auj, 'libelle' => 'PIRATÉ', 'type' => 'autre']])['ok'], 'B ne peut pas modifier l\'événement de A');
appel($sb, 'soloEvenementDelete', [$ev['id']]); appel($sb, 'soloCongeDelete', [$cg['id']]);
$ag = donnees(appel($sa, 'soloAgenda'), 'agenda A'); verif(count($ag['evenements']) === 3 && count($ag['conges']) === 1, 'B ne peut pas supprimer les données de A');
verif(!appel($sb, 'soloCongeSave', [['id' => $cg['id'], 'du' => $auj, 'au' => $auj]])['ok'], 'B ne peut pas modifier le congé de A');
$exp = donnees(appel($sb, 'soloExport'), 'export B'); verif($exp['profil']['email'] === 'b@solo.fr' && $exp['evenements'] === [] && strpos(json_encode($exp), 'a@solo.fr') === false, 'l\'export de B ne contient rien de A');

// 5. ISOLATION solo / entreprise : matrice complète sur tous les appels
$rm = new ReflectionMethod('Rpc', 'handlers'); $rm->setAccessible(true); $H = $rm->invoke(null);
$refusSolo = 0; $fuites = [];
foreach ($H as $nom => $h) {
    if (!empty($h['pub'])) continue;
    if (empty($h['solo'])) { $r = appel($sa, $nom, []); if ($r['ok']) $fuites[] = "solo → $nom"; else $refusSolo++; }
}
verif($fuites === [] && $refusSolo > 100, "le jeton solo est refusé sur les $refusSolo appels d'entreprise (fuites : " . implode(', ', $fuites) . ')');
$fuites = []; $n = 0;
foreach ($H as $nom => $h) {
    if (empty($h['solo']) || !empty($h['pub']) || $nom === 'logout') continue;
    foreach (['admin' => $ta, 'agent' => $tagent, 'éditeur' => $te] as $q => $tk) { $r = appel($tk, $nom, []); $n++; if ($r['ok']) $fuites[] = "$q → $nom"; }
}
verif($fuites === [] && $n >= 30, "les jetons d'entreprise (administrateur, agent, éditeur) sont refusés sur les $n appels solo (fuites : " . implode(', ', $fuites) . ')');
$r = appel(null, 'soloMoi'); verif(!$r['ok'], 'sans jeton : refusé');
try { Auth::userFromToken($sa); verif(false, 'userFromToken refuse un jeton solo'); } catch (SijilError $e) { verif($e->errCode === 'FORBIDDEN', 'userFromToken refuse un jeton solo'); }
// les tables d'entreprise ne sont jamais lues : aucune requête sur les préfixes c_
$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); verif(in_array('solos', $tables, true) && !in_array('c_alpha_solos', $tables, true), 'les tables solo sont communes, sans préfixe d\'entreprise');
// l'entreprise n'a aucun appel pour lire un solo : la liste des agents d'ALPHA ne contient pas les comptes solo
$ls = json_encode(donnees(appel($ta, 'agentsManage'), 'agentsManage ALPHA')); verif(strpos($ls, 'solo.fr') === false, 'les comptes solo n\'apparaissent chez aucune entreprise');

// 6. limites
$pdo->exec("DELETE FROM solo_evenements WHERE solo_id = '" . $ma['id'] . "'");
$st = $pdo->prepare('INSERT INTO solo_evenements (id, solo_id, jour, libelle) VALUES (?,?,?,?)'); for ($i = 0; $i < 200; $i++) $st->execute([bin2hex(random_bytes(8)), $ma['id'], $auj, 'x']);
verif(!appel($sa, 'soloEvenementSave', [['jour' => $auj, 'libelle' => 'de trop']])['ok'], '201e événement refusé');
$GLOBALS['SIJIL_CONFIG']['solo_max'] = 2; $pdo->exec("DELETE FROM cache WHERE k LIKE 'SL%'");
appel(null, 'soloLien', ['c@solo.fr']); $r = appel(null, 'soloVerifier', [jeton()]); verif(!$r['ok'] && stripos($r['error'], 'complet') !== false, 'plafond de comptes solo respecté');
unset($GLOBALS['SIJIL_CONFIG']['solo_max']);

// 7. interrupteur général : retirer solo_actif arrête toutes les sessions solo
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = false; $r = appel($sb, 'soloMoi'); verif(!$r['ok'] && $r['code'] === 'SESSION', 'solo_actif retiré : les sessions solo s\'arrêtent');
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true; verif(appel($sb, 'soloMoi')['ok'], 'solo_actif rétabli : la session reprend');

// 8. l'adresse est ajoutée à une entreprise : le compte solo est rattaché au contrôle suivant, jamais fusionné
donnees(appel($ta, 'agentCreate', [['nom' => 'B DEVENU AGENT', 'email' => 'b@solo.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'ajout de b@solo.fr chez ALPHA'); Tenants::useSans();
verif(appel($sb, 'soloMoi')['ok'], 'avant le contrôle des 24 h, la session continue');
$pdo->exec("UPDATE solos SET verifie_le = '2000-01-01 00:00:00' WHERE email = 'b@solo.fr'");
$r = appel($sb, 'soloMoi'); verif(!$r['ok'] && $r['code'] === 'SESSION', 'adresse devenue celle d\'une entreprise : la session solo s\'arrête');
verif($pdo->query("SELECT etat FROM solos WHERE email = 'b@solo.fr'")->fetchColumn() === 'rattache', 'le compte solo est « rattaché » (ses données restent, rien n\'est fusionné)');
appel(null, 'soloLien', ['b@solo.fr']); $nm = count(Mail::$sent);
verif(EmailEspaces::calculer('b@solo.fr')['code'] === 'ALPHA', 'la connexion oriente désormais vers ALPHA');

// 9. export et suppression à la demande
donnees(appel($sa, 'soloEvenementDelete', [$an['id']]), 'suppression d\'un événement');
verif(!appel($sa, 'soloSupprimer', ['oui'])['ok'] && !appel($sa, 'soloSupprimer', [''])['ok'], 'suppression refusée sans la confirmation SUPPRIMER');
$exp = donnees(appel($sa, 'soloExport'), 'export A'); verif($exp['profil']['email'] === 'a@solo.fr' && count($exp['conges']) === 1, 'export complet de ses propres données');
donnees(appel($sa, 'soloSupprimer', ['SUPPRIMER']), 'suppression A');
verif((int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = 'a@solo.fr'")->fetchColumn() === 0 && (int)$pdo->query("SELECT COUNT(*) FROM solo_evenements WHERE solo_id = '" . $ma['id'] . "'")->fetchColumn() === 0 && (int)$pdo->query("SELECT COUNT(*) FROM solo_conges WHERE solo_id = '" . $ma['id'] . "'")->fetchColumn() === 0, 'compte, événements et congés supprimés');
verif(!appel($sa, 'soloMoi')['ok'] && !appel($sa2, 'soloMoi')['ok'], 'les sessions du compte supprimé s\'arrêtent');
// déconnexion
$sc = nouveauSolo('d@solo.fr'); verif(appel($sc, 'soloMoi')['ok'], 'session D ouverte'); appel($sc, 'logout'); verif(!appel($sc, 'soloMoi')['ok'], 'déconnexion : la session solo s\'arrête');

echo "Sijil Solo, étape 3 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
