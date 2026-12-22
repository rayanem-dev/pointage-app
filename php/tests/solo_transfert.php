<?php
// Sijil Solo, étape 6 : transfert vers l'entreprise (jamais de fusion automatique) et passage au payant.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_transfert.php   (la base de TEST est vidée !)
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
function dernierCode(): string { foreach (array_reverse(Mail::$sent) as $m) if (isset($m['code'])) return (string)$m['code']; return ''; }
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true; $auj = Dates::today();

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'création ALPHA');
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];
// Awa a un espace solo bien rempli ; Karim aussi
foreach (['awa' => '14/14', 'karim' => '4/4'] as $n => $rot) { $t = nouveauSolo("$n@solo.fr"); $tk[$n] = $t; donnees(appel($t, 'soloRotationSave', [['rotation' => $rot, 'statut' => 'T', 'depuis' => $auj, 'nom' => ucfirst($n)]]), "rotation $n"); donnees(appel($t, 'soloEvenementSave', [['jour' => $auj, 'libelle' => "Anniversaire de $n secret", 'type' => 'anniversaire']]), "événement $n"); donnees(appel($t, 'soloCongeSave', [['du' => $auj, 'au' => $auj, 'libelle' => 'Congé privé']]), "congé $n"); }

// 1. l'entreprise ajoute Awa : rien n'est fusionné
donnees(appel($ta, 'agentCreate', [['nom' => 'AWA AGENT', 'email' => 'awa@solo.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'ajout d\'Awa'); Tenants::useSans();
$tawa = donnees(appel(null, 'login', ['awa@solo.fr', 'essai12345', 'ALPHA']), 'login Awa')['token'];
$liste = json_encode(donnees(appel($ta, 'agentsManage'), 'agents ALPHA')); verif(strpos($liste, 'secret') === false && strpos($liste, 'Congé privé') === false, 'aucun événement ni congé personnel ne passe chez l\'entreprise');
$awaChez = null; foreach (donnees(appel($ta, 'agentsManage'), 'agents')['agents'] ?? donnees(appel($ta, 'agentsManage'), 'agents') as $a) if (($a['email'] ?? '') === 'awa@solo.fr') $awaChez = $a;
verif($awaChez !== null && ($awaChez['rotation'] ?? '') !== '14/14', 'la rotation personnelle n\'est PAS appliquée automatiquement');

// 2. proposition de transfert : seulement pour la personne concernée
verif(donnees(appel($tawa, 'soloTransfertEtat'), 'état Awa') === ['disponible' => true], 'Awa se voit proposer de récupérer son espace');
verif(donnees(appel($ta, 'soloTransfertEtat'), 'état admin') === ['disponible' => false], 'l\'administrateur (autre adresse) n\'a rien à récupérer');
verif(!appel($tawa, 'soloTransfertAccepter', [['code' => '000000']])['ok'], 'sans code demandé : refusé');
$n0 = count(Mail::$sent); verif(donnees(appel($tawa, 'soloTransfertDemander'), 'demande de code') === ['envoye' => true] && count(Mail::$sent) === $n0 + 1 && Mail::$sent[$n0]['to'] === 'awa@solo.fr', 'le code part à l\'adresse du compte solo (pas à une autre)');
$code = dernierCode(); verif(strlen($code) === 6, 'code à 6 chiffres');
$r = appel($tawa, 'soloTransfertAccepter', [['code' => $code === '000000' ? '111111' : '000000']]); verif(!$r['ok'] && $r['code'] === 'CODE', 'mauvais code refusé');
$pdo->exec("UPDATE solos SET transfere_le = NULL"); // (rien d'appliqué jusqu'ici)
// un autre compte d'entreprise ne peut pas utiliser le code d'Awa
donnees(appel($ta, 'agentCreate', [['nom' => 'PIRATE', 'email' => 'pirate@alpha.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'pirate'); Tenants::useSans();
$tpir = donnees(appel(null, 'login', ['pirate@alpha.fr', 'essai12345', 'ALPHA']), 'login pirate')['token'];
verif(!appel($tpir, 'soloTransfertDemander')['ok'] && !appel($tpir, 'soloTransfertAccepter', [['code' => $code]])['ok'], 'un autre agent ne peut ni demander ni utiliser le code');

// 3. acceptation : rotation + export, rien d'autre
$r = donnees(appel($tawa, 'soloTransfertAccepter', [['code' => $code, 'rotation' => true, 'export' => true]]), 'acceptation');
verif($r['rotation'] === '14/14' && count($r['export']['evenements']) === 1 && count($r['export']['conges']) === 1 && $r['export']['profil']['email'] === 'awa@solo.fr', 'rotation reprise et export de SES données');
verif(strpos(json_encode($r), 'karim') === false, 'rien du compte de Karim dans l\'export');
$awaChez = null; foreach (donnees(appel($ta, 'agentsManage'), 'agents')['agents'] ?? donnees(appel($ta, 'agentsManage'), 'agents') as $a) if (($a['email'] ?? '') === 'awa@solo.fr') $awaChez = $a;
verif(($awaChez['rotation'] ?? '') === '14/14', 'la rotation de l\'agent est maintenant 14/14');
verif(!appel($tawa, 'soloTransfertAccepter', [['code' => $code]])['ok'], 'le code ne sert qu\'une fois');
verif(donnees(appel($tawa, 'soloTransfertEtat'), 'état après') === ['disponible' => false], 'plus rien à récupérer après le transfert');
verif($pdo->query("SELECT etat FROM solos WHERE email = 'awa@solo.fr'")->fetchColumn() === 'rattache' && !appel($tk['awa'], 'soloMoi')['ok'], 'le compte solo d\'Awa est rattaché, sa session solo est arrêtée');

// 4. refus de l'export et de la rotation, et suppression ensuite
donnees(appel($ta, 'agentCreate', [['nom' => 'KARIM AGENT', 'email' => 'karim@solo.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'ajout de Karim'); Tenants::useSans();
$tk2 = donnees(appel(null, 'login', ['karim@solo.fr', 'essai12345', 'ALPHA']), 'login Karim')['token'];
appel($tk2, 'soloTransfertDemander'); $c2 = dernierCode();
$r = donnees(appel($tk2, 'soloTransfertAccepter', [['code' => $c2, 'rotation' => false, 'export' => false, 'supprimer' => true]]), 'acceptation sans rien');
verif($r['rotation'] === null && $r['export'] === null && $r['supprime'] === true && (int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = 'karim@solo.fr'")->fetchColumn() === 0, 'sans rotation ni export, avec suppression du compte solo');
verif((int)$pdo->query("SELECT COUNT(*) FROM solo_evenements WHERE libelle LIKE '%karim%'")->fetchColumn() === 0, 'ses événements sont supprimés');

// 5. trop d'essais
nouveauSolo('lea@solo.fr'); donnees(appel($ta, 'agentCreate', [['nom' => 'LEA', 'email' => 'lea@solo.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'Léa'); Tenants::useSans();
$tl = donnees(appel(null, 'login', ['lea@solo.fr', 'essai12345', 'ALPHA']), 'login Léa')['token']; appel($tl, 'soloTransfertDemander'); $cl = dernierCode();
for ($i = 0; $i < 5; $i++) appel($tl, 'soloTransfertAccepter', [['code' => '999998']]);
verif(!appel($tl, 'soloTransfertAccepter', [['code' => $cl]])['ok'], 'après 5 essais, même le bon code est refusé (nouveau code nécessaire)');

// 6. fermé : rien n'est proposé
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = false; verif(donnees(appel($tl, 'soloTransfertEtat'), 'état fermé') === ['disponible' => false] && !appel($tl, 'soloTransfertDemander')['ok'], 'solo fermé : aucun transfert proposé'); $GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;

// 7. l'agent quitte l'entreprise : son compte solo se rouvre, historique intact
$bid = null; foreach (donnees(appel($ta, 'agentsManage'), 'agents')['agents'] ?? donnees(appel($ta, 'agentsManage'), 'agents') as $a) if (($a['email'] ?? '') === 'awa@solo.fr') $bid = $a['id'];
donnees(appel($ta, 'agentUpdate', [$bid, ['actif' => '0']]), 'Awa désactivée'); Tenants::useSans();
$sa = nouveauSolo('awa@solo.fr'); verif($sa !== '' && donnees(appel($sa, 'soloMoi'), 'Awa revient')['rotation'] === '14/14', 'adresse libérée : le compte solo se rouvre avec sa rotation');
verif(count(donnees(appel($sa, 'soloAgenda'), 'agenda Awa')['evenements']) === 1, 'ses événements sont intacts');

// 8. passage au payant : l'éditeur convertit un compte solo en entreprise
$tn = nouveauSolo('boss@solo.fr'); donnees(appel($tn, 'soloRotationSave', [['rotation' => '28/28', 'statut' => 'R', 'depuis' => $auj, 'nom' => 'Boss']]), 'rotation Boss');
donnees(appel($tn, 'soloEvenementSave', [['jour' => $auj, 'libelle' => 'Mon histoire', 'type' => 'autre']]), 'événement Boss');
verif(!appel($ta, 'soloConvertir', [['email' => 'boss@solo.fr', 'code' => 'BOSSCO', 'nom' => 'BOSS CO']])['ok'], 'réservé à l\'éditeur');
verif(!appel($te, 'soloConvertir', [['email' => 'inconnu@solo.fr', 'code' => 'ZZZ', 'nom' => 'ZZZ']])['ok'], 'aucun compte solo pour cette adresse : refusé');
verif(!appel($te, 'soloConvertir', [['email' => 'admin@alpha.fr', 'code' => 'ZZZ', 'nom' => 'ZZZ']])['ok'], 'adresse déjà dans une entreprise : refusé');
$cv = donnees(appel($te, 'soloConvertir', [['email' => 'boss@solo.fr', 'code' => 'BOSSCO', 'nom' => 'BOSS CO', 'statut' => 'essai']]), 'conversion');
verif($cv['client']['code'] === 'BOSSCO' && $cv['admin']['email'] === 'boss@solo.fr' && $cv['admin']['password'] !== '', 'l\'entreprise est créée, l\'adresse du solo en est l\'administrateur');
verif($pdo->query("SELECT etat FROM solos WHERE email = 'boss@solo.fr'")->fetchColumn() === 'rattache' && !appel($tn, 'soloMoi')['ok'], 'le compte solo est rattaché, sa session solo s\'arrête');
verif(EmailEspaces::calculer('boss@solo.fr')['code'] === 'BOSSCO', 'la connexion oriente vers la nouvelle entreprise');
$tb = donnees(appel(null, 'login', ['boss@solo.fr', $cv['admin']['password'], 'BOSSCO']), 'login Boss'); $tbt = $tb['token'];
verif(donnees(appel($tbt, 'soloTransfertEtat'), 'état Boss') === ['disponible' => true], 'le nouvel administrateur peut récupérer son historique');
appel($tbt, 'soloTransfertDemander'); $r = donnees(appel($tbt, 'soloTransfertAccepter', [['code' => dernierCode()]]), 'Boss récupère');
verif($r['rotation'] === '28/28' && $r['export']['evenements'][0]['libelle'] === 'Mon histoire', 'historique conservé : rotation et événements récupérés');

echo "Sijil Solo, étape 6 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
