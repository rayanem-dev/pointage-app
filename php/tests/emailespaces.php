<?php
// Sijil Solo, étape 1 : où est enregistrée une adresse e-mail ? (entreprise active, conflit, entreprises inactives, solo.)
// SIJIL_CONFIG=/chemin/config-test.php php tests/emailespaces.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
$res = fn(string $e) => EmailEspaces::calculer($e);

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
// 0. sans annuaire (installation à une seule société) : la fonction publique ne répond rien
verif(EmailEspaces::appelPublic('x@y.fr') === null, 'sans annuaire : aucune réponse publique');
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
foreach ([['ALPHA', 'ALPHA SARL', 'admin@alpha.fr'], ['BETA', 'BETA SPA', 'admin@beta.fr'], ['GAMMA', 'GAMMA EURL', 'admin@gamma.fr']] as [$c, $n, $m])
    donnees(appel($te, 'clientCreate', [['code' => $c, 'nom' => $n, 'admin_email' => $m, 'admin_password' => 'motdepasse1']]), 'création ' . $c);
$tok = []; foreach (['ALPHA' => 'admin@alpha.fr', 'BETA' => 'admin@beta.fr', 'GAMMA' => 'admin@gamma.fr'] as $c => $m) $tok[$c] = donnees(appel(null, 'login', [$m, 'motdepasse1', $c]), 'login ' . $c)['token'];
$ajoute = function (string $code, string $email, array $plus = []) use ($tok) { return appel($tok[$code], 'agentCreate', [array_merge(['nom' => 'PERSONNE ' . $code, 'email' => $email, 'role' => 'agent', 'password' => 'essai12345'], $plus)]); };
$statut = fn(string $code, array $patch) => donnees(appel($te, 'clientUpdate', [$code, $patch]), 'statut ' . $code);

// 1. une seule entreprise active : on l'affiche directement
$r = $ajoute('ALPHA', 'dupont@x.fr'); verif($r['ok'], 'agent créé chez ALPHA' . ($r['ok'] ? '' : ' : ' . $r['error']));
$e = $res('dupont@x.fr'); verif($e['etat'] === 'entreprise' && $e['code'] === 'ALPHA' && $e['nom'] === 'ALPHA SARL', 'une entreprise active : redirection vers elle');
verif($res('  Dupont@X.FR ')['code'] === 'ALPHA', 'majuscules et espaces ignorés');
// la réponse ne contient rien d'autre que l'état, le code et le nom
verif(array_keys($e) === ['etat', 'code', 'nom'], 'la réponse ne divulgue rien d\'autre (pas d\'identifiant, de rôle, de date)');

// 2. aucune entreprise : solo
verif($res('inconnu@x.fr')['etat'] === 'solo', 'adresse inconnue : solo');
verif($res('pas une adresse')['etat'] === 'solo' && $res('')['etat'] === 'solo', 'adresse invalide : solo (rien trouvé)');

// 3. deux entreprises actives : conflit, avec les noms
$ajoute('BETA', 'dupont@x.fr');
$e = $res('dupont@x.fr'); verif($e['etat'] === 'conflit' && count($e['entreprises']) === 2, 'deux entreprises actives : conflit');
verif(array_column($e['entreprises'], 'code') === ['ALPHA', 'BETA'], 'le conflit nomme les deux entreprises');

// 4. suspendue : l'autre, active, reste proposée
$statut('BETA', ['statut' => 'suspendu']);
$e = $res('dupont@x.fr'); verif($e['etat'] === 'entreprise' && $e['code'] === 'ALPHA', 'une suspendue et une active : l\'active');

// 5. échue (même pendant la consultation seule) : pas active ; l'autre active est proposée
$statut('BETA', ['statut' => 'actif', 'fin_licence' => date('Y-m-d', time() - 5 * 86400)]);
$e = $res('dupont@x.fr'); verif($e['etat'] === 'entreprise' && $e['code'] === 'ALPHA', 'une échue (consultation seule) et une active : l\'active');

// 6. toutes inactives : message, jamais le solo
$statut('ALPHA', ['statut' => 'suspendu']);
$e = $res('dupont@x.fr'); verif($e['etat'] === 'inactive', 'toutes suspendues ou échues : inactive, pas de solo');
$raisons = []; foreach ($e['entreprises'] as $x) $raisons[$x['code']] = $x['raison'];
verif(($raisons['ALPHA'] ?? '') === 'suspendue' && ($raisons['BETA'] ?? '') === 'echue', 'les raisons sont données (suspendue, échue)');
$statut('BETA', ['fin_licence' => date('Y-m-d', time() - 90 * 86400)]);
$raisons = []; foreach ($res('dupont@x.fr')['entreprises'] as $x) $raisons[$x['code']] = $x['raison'];
verif(($raisons['BETA'] ?? '') === 'bloquee', 'après les 30 jours de consultation seule : bloquée');
verif($res('dupont@x.fr')['etat'] !== 'solo', 'même bloquée, jamais de repli sur le solo (la facturation ne se contourne pas)');

// 7. retour à l'état actif
$statut('ALPHA', ['statut' => 'actif']); $statut('BETA', ['fin_licence' => '']);
verif($res('dupont@x.fr')['etat'] === 'conflit', 'les deux de nouveau actives : conflit');

// 8. agent désactivé = pas d'entreprise ; matériel ignoré
$ag = null; foreach (donnees(appel($tok['BETA'], 'agentsManage', ['list']), 'liste BETA') ?? [] as $a) if (($a['email'] ?? '') === 'dupont@x.fr') $ag = $a;
if (!$ag) { $l = donnees(appel($tok['BETA'], 'agentsList'), 'agentsList BETA'); foreach (($l['agents'] ?? $l) as $a) if (($a['email'] ?? '') === 'dupont@x.fr') $ag = $a; }
verif($ag !== null, 'agent retrouvé chez BETA');
if ($ag) { donnees(appel($tok['BETA'], 'agentUpdate', [$ag['id'], ['actif' => '0']]), 'désactivation'); verif($res('dupont@x.fr')['etat'] === 'entreprise' && $res('dupont@x.fr')['code'] === 'ALPHA', 'agent désactivé chez BETA : seule ALPHA compte'); }
$v = appel($tok['GAMMA'], 'agentCreate', [['nom' => 'CAMION', 'email' => 'camion@x.fr', 'type' => 'vehicule', 'role' => 'agent']]);
verif($res('camion@x.fr')['etat'] === 'solo', 'matériel (véhicule) ignoré');

// 9. l'espace éditeur compte (code ADMIN) ; la démonstration jamais
$e = $res('editeur@t.fr'); verif($e['etat'] === 'entreprise' && $e['code'] === 'ADMIN', 'l\'adresse de l\'éditeur est dans l\'espace éditeur (ADMIN)');
Tenants::creer(['code' => Demo::CODE, 'nom' => 'Démonstration', 'admin_email' => 'demo@x.fr', 'admin_password' => 'demo12345']);
verif($res('demo@x.fr')['etat'] === 'solo', 'la démonstration ne compte jamais');

// 10. contrôle à la création d'un agent : avertissement si l'adresse est dans une AUTRE entreprise active
$c = donnees(appel($tok['GAMMA'], 'emailControle', ['dupont@x.fr']), 'contrôle');
verif(array_column($c['autres'], 'code') === ['ALPHA'], 'contrôle : signale l\'autre entreprise active (BETA l\'a désactivé)');
$c = donnees(appel($tok['ALPHA'], 'emailControle', ['dupont@x.fr']), 'contrôle ALPHA');
verif(!in_array('ALPHA', array_column($c['autres'], 'code'), true), 'contrôle : l\'entreprise courante n\'est jamais citée');
$c = donnees(appel($tok['ALPHA'], 'emailControle', ['libre@x.fr']), 'contrôle libre'); verif($c['autres'] === [], 'contrôle : adresse libre = aucun avertissement');
$tagent = donnees(appel(null, 'login', ['dupont@x.fr', 'essai12345', 'ALPHA']), 'login agent')['token'];
verif(!appel($tagent, 'emailControle', ['x@y.fr'])['ok'], 'le contrôle est réservé à l\'administrateur');

// 11. appel public : limité par adresse IP ; aucun jeton nécessaire ; temps minimal
$t0 = microtime(true); $p = appel(null, 'emailResoudre', ['inconnu@x.fr']); $dt = microtime(true) - $t0;
verif($p['ok'] && $p['data']['etat'] === 'solo', 'appel public : réponse sans jeton');
verif($dt >= 0.14, 'temps de réponse minimal (pas de différence mesurable entre adresse connue et inconnue)');
$refus = false; for ($i = 0; $i < 40; $i++) { $r = appel(null, 'emailResoudre', ['a' . $i . '@x.fr']); if (!$r['ok']) { $refus = true; break; } }
verif($refus, 'appel public : limité (30 par minute et par adresse IP)');

echo "Sijil Solo, étape 1 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
