<?php
// Démonstration publique (entreprise DEMO) et demandes d'essai (prospects) : création, connexion « demo », profils, blocages, limites, e-mails coupés, formulaire public, conversion.
// SIJIL_CONFIG=/chemin/config-test.php php tests/demo.php   (la base de TEST est vidée ! la config doit avoir 'mail_capture' => true)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
function refuse(array $r, string $re): bool { return !$r['ok'] && preg_match($re, $r['error']) === 1; }

// 1. espace de l'éditeur + une société cliente (l'annuaire devient actif) : la démonstration n'existe pas encore
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur');
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ACME', 'nom' => 'ACME SARL', 'admin_email' => 'admin@acme.fr', 'admin_password' => 'acmepw123']]), 'create ACME');
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['demo'] === false, 'pas de démonstration tant qu\'elle n\'est pas créée');
verif(donnees(appel($te, 'demoStatus'), 'demoStatus')['existe'] === false, 'statut : démonstration absente');
verif(refuse(appel(null, 'login', ['demo', 'demo', '']), '/incorrect|requis|inconnu/'), 'connexion « demo » refusée tant que la démonstration n\'existe pas');
$ta = donnees(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), 'login ACME')['token'];
verif(refuse(appel($ta, 'demoReset'), '/diteur|FORBIDDEN|Réservé/i'), 'création de la démonstration réservée à l\'éditeur');
verif(refuse(appel($ta, 'prospects'), '/diteur|Réservé/i'), 'prospects réservés à l\'éditeur');

// 2. création de la démonstration par l'éditeur
$t0 = microtime(true); $r = donnees(appel($te, 'demoReset'), 'demoReset'); $duree = round(microtime(true) - $t0, 1);
verif($r && $r['ok'] && $r['agents'] === 17 && count($r['comptes']) === 4 && $r['motdepasse'] === 'demo', 'démonstration créée (17 agents et matériels, 4 comptes) en ' . $duree . ' s');
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['demo'] === true, 'la page de connexion propose la démonstration');
$st = donnees(appel($te, 'demoStatus'), 'demoStatus'); verif($st['existe'] === true && $st['derniere'] === Dates::today(), 'statut : démonstration présente, remise à zéro datée d\'aujourd\'hui');

// 3. connexion « demo / demo » (sans code), puis les quatre profils
$d = donnees(appel(null, 'login', ['demo', 'demo', '']), 'login demo'); $tdemo = $d['token'] ?? '';
$me = donnees(appel($tdemo, 'me'), 'me demo');
verif($me['user']['role'] === 'admin' && $me['demo'] && count($me['demo']['profils']) === 4 && $me['demo']['profil'] === 'demo', 'demo : administrateur, sélecteur de profils (4)');
foreach (['demo-chef' => 'chef', 'demo-agent' => 'agent', 'demo-client' => 'client'] as $id => $role) {
    $x = donnees(appel(null, 'login', [$id, 'demo', 'DEMO']), 'login ' . $id);
    verif($x && donnees(appel($x['token'], 'me'), 'me ' . $id)['user']['role'] === $role, "$id : rôle $role");
}
$sw = donnees(appel($tdemo, 'demoSwitch', ['demo-chef']), 'demoSwitch');
verif($sw && donnees(appel($sw['token'], 'me'), 'me switch')['user']['role'] === 'chef', 'bascule vers le profil responsable sans mot de passe');
verif(refuse(appel($ta, 'demoSwitch', ['demo']), '/démonstration/i'), 'bascule refusée hors démonstration (ACME)');
verif(refuse(appel($tdemo, 'demoSwitch', ['inconnu']), '/inconnu/i'), 'profil inconnu refusé');

// 4. mot de passe public : jamais de blocage
for ($i = 0; $i < 12; $i++) appel(null, 'login', ['demo', 'mauvais', '']);
verif(donnees(appel(null, 'login', ['demo', 'demo', '']), 'login après essais ratés') !== null, 'pas de blocage après 12 mots de passe faux (mot de passe public)');
for ($i = 0; $i < 9; $i++) appel(null, 'login', ['admin@acme.fr', 'faux', 'ACME']);
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), '/Trop de tentatives/'), 'le blocage reste actif pour une vraie société');

// 5. actions désactivées dans la démonstration
verif(refuse(appel($tdemo, 'passwordOwn', ['demo', 'nouveau123']), '/Désactivé/'), 'changement de mot de passe désactivé');
verif(refuse(appel($tdemo, 'backupCreate', [[]]), '/Désactivé/'), 'sauvegarde désactivée');
verif(refuse(appel($tdemo, 'vider', [['quoi' => 'tout', 'confirm' => 'VIDER']]), '/Désactivé/'), 'vidage désactivé');
verif(refuse(appel($tdemo, 'backupRestore', [[]]), '/Désactivé/'), 'restauration désactivée');

// 6. contenu fictif complet
$ag = donnees(appel($tdemo, 'agentsManage'), 'agentsManage'); $n = is_array($ag) ? count($ag['agents'] ?? $ag) : 0;
verif($n >= 18, "agents et matériels présents ($n)");
$dem = donnees(appel($tdemo, 'demandesList', []), 'demandes'); verif(is_array($dem) && count($dem['demandes'] ?? $dem) >= 5, 'demandes à tous les stades');
$pt = donnees(appel($tdemo, 'gridMonth', [substr(Dates::today(), 0, 7)]), 'pointage'); verif($pt !== null && count($pt['rows'] ?? []) >= 17, 'pointage du mois lisible (17 lignes)');
$mail0 = count(Mail::$sent);
$cr = appel($tdemo, 'agentCreate', [['nom' => 'NOUVEL AGENT', 'email' => 'nouvel@essai.fr', 'fonction' => 'Magasinier', 'password' => 'agent1234']]);
verif(count(Mail::$sent) === $mail0, 'aucun e-mail n\'est envoyé depuis la démonstration' . ($cr['ok'] ? '' : ' (' . $cr['error'] . ')'));
verif(Tenants::dans('DEMO', fn() => Mail::send(['to' => 'x@y.fr', 'subject' => 's', 'body' => 'b'])) === false, 'Mail::send coupé dans la démonstration');
verif(refuse(appel($tdemo, 'depotAdd', [['nom' => 'gros.pdf', 'mime' => 'application/pdf', 'base64' => base64_encode(str_repeat('A', 2 * 1024 * 1024 + 10))]]), '/2 Mo/'), 'fichier de plus de 2 Mo refusé');

// 7. remise à zéro : tout revient à l'état initial (et l'ajout d'un agent disparaît)
$r2 = donnees(appel($te, 'demoReset'), 'demoReset 2');
$ag2 = donnees(appel(donnees(appel(null, 'login', ['demo', 'demo', '']), 'login 2')['token'], 'agentsManage'), 'agentsManage 2'); $n2 = is_array($ag2) ? count($ag2['agents'] ?? $ag2) : 0;
verif($r2 && $r2['agents'] === 17 && $cr['ok'] && $n2 === $n, "remise à zéro : l'agent ajouté a disparu ($n2 agents, comme au départ)");
Props::set('DEMO_LAST', Dates::today()); verif(Demo::tick() === null, 'tâche planifiée : rien à faire si déjà remise à zéro aujourd\'hui');
Store::withPrefixe('', fn() => Props::set('DEMO_LAST', '2000-01-01'));
$heure = (new DateTime('now', new DateTimeZone('Africa/Algiers')))->format('H:i');
$t = Demo::tick(); verif($heure >= '03:00' ? ($t !== null && $t['ok']) : $t === null, 'tâche planifiée : remise à zéro ' . ($heure >= '03:00' ? 'effectuée après 3 h' : 'attendue avant 3 h') . " ($heure)");

function soumis(array $a) { Tenants::useSans(); try { return ['ok' => true, 'data' => Store::withPrefixe('', fn() => Prospects::soumettre($a))]; } catch (SijilError $e) { return ['ok' => false, 'error' => $e->getMessage()]; } }
verif(!appel(null, 'prospectSubmit', [['societe' => 'SPAM', 'email' => 'spam@x.fr']])['ok'], 'plus aucun dépôt public de demande d\'essai (la vitrine JawlaDev les reçoit)');
// 8. demandes d'essai : formulaire public → console de l'éditeur → client
$p = soumis(['societe' => 'TRANSPORTS ZEDIRA', 'nom' => 'M. Zedira', 'email' => 'Contact@Zedira.dz', 'tel' => '0550 00 00 00', 'message' => "15 agents, 2 sites\nrotations 28/28"]);
verif($p['ok'], 'demande d\'essai déposée sans connexion' . ($p['ok'] ? '' : ' : ' . $p['error']));
verif(count(array_filter(Mail::$sent, fn($m) => ($m['to'] ?? '') === 'contact@jawladev.com' && strpos($m['subject'], 'ZEDIRA') !== false)) === 1, 'l\'éditeur est prévenu par e-mail');
soumis(['societe' => 'TRANSPORTS ZEDIRA', 'email' => 'contact@zedira.dz', 'message' => 'Précision : 20 agents']);
$lp = donnees(appel($te, 'prospects'), 'prospects'); verif(count($lp) === 1 && $lp[0]['email'] === 'contact@zedira.dz' && $lp[0]['message'] === 'Précision : 20 agents', 'même e-mail : la demande est mise à jour, pas dupliquée');
verif(soumis(['societe' => 'ROBOT', 'email' => 'bot@x.fr', 'site' => 'http://spam'])['ok'] && count(donnees(appel($te, 'prospects'), 'prospects')) === 1, 'champ piège rempli : rien n\'est enregistré');
verif(refuse(soumis(['societe' => 'X', 'email' => 'a@b.fr']), '/société/'), 'nom de société trop court refusé');
verif(refuse(soumis(['societe' => 'ZEDIRA 2', 'email' => 'pas-un-email']), '/e-mail/i'), 'e-mail invalide refusé');
$u = donnees(appel($te, 'prospectUpdate', [$lp[0]['id'], ['statut' => 'contacté', 'note' => 'Rappelé le 21/11']]), 'prospectUpdate'); verif($u['statut'] === 'contacté' && $u['note'] === 'Rappelé le 21/11', 'statut et note modifiés');
verif(refuse(appel($te, 'prospectUpdate', [$lp[0]['id'], ['statut' => 'nimporte']]), '/Statut invalide/'), 'statut invalide refusé');
$cv = donnees(appel($te, 'prospectConvertir', [$lp[0]['id'], ['code' => 'ZEDIRA', 'jours' => 30, 'envoyer' => true]]), 'prospectConvertir');
verif($cv && $cv['client']['code'] === 'ZEDIRA' && $cv['envoye'] === true && $cv['client']['fin_licence'] === Dates::addDays(Dates::today(), 30), 'prospect converti en client en essai de 30 jours');
verif(count(array_filter(Mail::$sent, fn($m) => ($m['to'] ?? '') === 'contact@zedira.dz')) === 1, 'accès envoyés par e-mail au prospect');
verif(donnees(appel(null, 'login', ['contact@zedira.dz', $cv['admin']['password'] ?? 'x', 'ZEDIRA']), 'login nouveau client') !== null, 'le nouveau client se connecte avec les accès reçus');
verif(refuse(appel($te, 'prospectConvertir', [$lp[0]['id'], ['code' => 'ZEDIRA2']]), '/déjà/'), 'double conversion refusée');
verif(donnees(appel($te, 'prospects'), 'prospects')[0]['statut'] === 'converti', 'statut « converti » dans la console');

echo "\n$ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
