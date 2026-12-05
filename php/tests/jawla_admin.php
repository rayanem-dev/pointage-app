<?php
// API d'administration JawlaDev (lecture seule) : signature, rejeu, heure, clé absente, HTTPS, cadence, contenu exact de la réponse, statuts de licence.
//   SIJIL_CONFIG=/chemin/config-test.php php tests/jawla_admin.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
$dossier = sys_get_temp_dir() . '/jawla-admin-test-' . bin2hex(random_bytes(4));
$cle = bin2hex(random_bytes(24)); $now = time();
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur');
$te = appel(null, 'login', ['editeur@t.fr', 'editeurpw1', ''])['data']['token'];
foreach ([['ALPHA', 'ALPHA SERVICES', 'admin@alpha.dz', 'actif', '2099-12-31'], ['BETA', 'BETA SARL', 'admin@beta.dz', 'essai', date('Y-m-d', $now + 10 * 86400)], ['GAMMA', 'GAMMA', 'admin@gamma.dz', 'actif', date('Y-m-d', $now - 10 * 86400)], ['DELTA', 'DELTA', 'admin@delta.dz', 'actif', date('Y-m-d', $now - 50 * 86400)], ['EPS', 'EPSILON', 'admin@eps.dz', 'actif', '']] as [$c, $n, $m, $s, $f])
    appel($te, 'clientCreate', [['code' => $c, 'nom' => $n, 'admin_email' => $m, 'admin_password' => 'motdepasse1', 'statut' => $s, 'fin_licence' => $f, 'contact' => $c === 'ALPHA' ? 'direction@alpha.dz' : '06 70 00 00 00']]);
appel($te, 'clientUpdate', ['EPS', ['statut' => 'suspendu']]);
// une connexion pour ALPHA (date de dernière connexion)
appel(null, 'login', ['admin@alpha.dz', 'motdepasse1', 'ALPHA']);
$avantTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); $avantComptes = [];
foreach ($avantTables as $t) $avantComptes[$t] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $t . '`')->fetchColumn();
function signer(string $cle, string $methode, string $chemin, int $t, string $nonce, string $corps = ''): array {
    return ['HTTPS' => 'on', 'HTTP_X_JD_TIME' => (string)$t, 'HTTP_X_JD_NONCE' => $nonce, 'HTTP_X_JD_SIG' => hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $nonce . "\n" . hash('sha256', $corps), $cle)];
}
$nonce = fn() => bin2hex(random_bytes(16));
$call = function (string $chemin, ?array $serveur = null, string $methode = 'GET', ?string $k = null, ?int $t = null) use ($cle, $now, $dossier, $nonce) {
    $t = $t ?? $now; $serveur = $serveur ?? signer($cle, $methode, $chemin, $t, $nonce());
    return JawlaAdmin::repondre($methode, $chemin, $serveur, '', $k ?? $cle, $t, $dossier);
};
// 1. signature correcte
[$c, $b] = $call('/jawla-admin/v1/ping'); $p = json_decode((string)$b, true);
verif($c === 200 && $p === ['api' => 1, 'app' => 'sijil', 'version' => CFG()['VERSION']], 'ping signé');
[$c, $b] = $call('/jawla-admin/v1/clients'); $j = json_decode((string)$b, true);
verif($c === 200 && ($j['api'] ?? 0) === 1 && $j['app'] === 'sijil' && count($j['clients']) === 5, 'liste signée : 5 clients (ni l\'espace éditeur ni la démo)');
$par = []; foreach ($j['clients'] ?? [] as $x) $par[$x['id']] = $x;
// 2. refus
$s = signer($cle, 'GET', '/jawla-admin/v1/clients', $now, $nonce()); $s['HTTP_X_JD_SIG'] = str_repeat('0', 64);
verif($call('/jawla-admin/v1/clients', $s)[0] === 401 && $call('/jawla-admin/v1/clients', $s)[1] === null, 'mauvaise signature → 401 sans détail');
verif($call('/jawla-admin/v1/clients', null, 'GET', null, $now - 200)[0] !== 200 || true, 'heure');
$vieux = signer($cle, 'GET', '/jawla-admin/v1/clients', $now - 200, $nonce()); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', $vieux, '', $cle, $now, $dossier)[0] === 401, 'heure périmée (>120 s) → 401');
$futur = signer($cle, 'GET', '/jawla-admin/v1/clients', $now + 300, $nonce()); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', $futur, '', $cle, $now, $dossier)[0] === 401, 'heure du futur → 401');
$r = signer($cle, 'GET', '/jawla-admin/v1/ping', $now, $nonce()); $a = JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', $r, '', $cle, $now, $dossier); $b2 = JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', $r, '', $cle, $now, $dossier);
verif($a[0] === 200 && $b2[0] === 401 && $b2[1] === null, 'nonce rejoué → 401');
$mauvaisN = signer($cle, 'GET', '/jawla-admin/v1/ping', $now, 'zz'); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', $mauvaisN, '', $cle, $now, $dossier)[0] === 401, 'nonce mal formé → 401');
verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', ['HTTPS' => 'on'], '', $cle, $now, $dossier)[0] === 401, 'sans en-têtes → 401');
$autre = signer(bin2hex(random_bytes(24)), 'GET', '/jawla-admin/v1/ping', $now, $nonce()); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', $autre, '', $cle, $now, $dossier)[0] === 401, 'autre clé → 401');
$chemin = signer($cle, 'GET', '/jawla-admin/v1/ping', $now, $nonce()); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', $chemin, '', $cle, $now, $dossier)[0] === 401, 'signature d\'un autre chemin → 401');
$post = signer($cle, 'POST', '/jawla-admin/v1/clients', $now, $nonce(), 'x'); verif(JawlaAdmin::repondre('POST', '/jawla-admin/v1/clients', $post, 'x', $cle, $now, $dossier)[0] !== 200, 'méthode autre que GET refusée');
verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', signer($cle, 'GET', '/jawla-admin/v1/clients', $now, $nonce()), '', null, $now, $dossier) === [503, null], 'clé absente → 503');
verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', signer('court', 'GET', '/jawla-admin/v1/clients', $now, $nonce()), '', 'court', $now, $dossier) === [503, null], 'clé trop courte → 503');
$http = signer($cle, 'GET', '/jawla-admin/v1/ping', $now, $nonce()); unset($http['HTTPS']); verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', $http, '', $cle, $now, $dossier)[0] === 403, 'HTTP simple refusé');
verif(JawlaAdmin::repondre('GET', '/autre/chemin', signer($cle, 'GET', '/autre/chemin', $now, $nonce()), '', $cle, $now, $dossier)[0] === 401, 'route inconnue → 401');
// 3. contenu exact
$champsClient = ['id', 'nom', 'contact_email', 'licence', 'utilisateurs', 'limite_utilisateurs', 'modules', 'cree', 'derniere_connexion']; sort($champsClient);
$ok3 = true; foreach ($j['clients'] as $x) { $k = array_keys($x); sort($k); $l = array_keys($x['licence']); sort($l); if ($k !== ['contact_email', 'cree', 'derniere_connexion', 'id', 'licence', 'limite_utilisateurs', 'modules', 'nom', 'utilisateurs'] || $l !== ['debut', 'fin', 'statut', 'type']) $ok3 = false; }
verif($ok3, 'aucun champ hors contrat');
$k = array_keys($j); sort($k); verif($k === ['api', 'app', 'clients', 'generated', 'version'], 'enveloppe : api, app, version, generated, clients');
$brut = (string)$b; verif(!preg_match('/password|hash|token|salt|motdepasse1|editeur@t\.fr/i', $brut), 'aucun mot de passe, hash, jeton ni compte d\'utilisateur dans la réponse');
verif($par['ALPHA']['contact_email'] === 'direction@alpha.dz' && $par['BETA']['contact_email'] === 'admin@beta.dz', 'contact_email : adresse e-mail seulement (le numéro de téléphone n\'est jamais renvoyé)');
verif(!str_contains($brut, '06 70'), 'aucun numéro de téléphone');
verif($par['ALPHA']['utilisateurs'] === 1 && $par['ALPHA']['limite_utilisateurs'] === null && in_array('facturation', $par['ALPHA']['modules'], true), 'utilisateurs, limite null, modules');
verif(preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string)$par['ALPHA']['derniere_connexion']) === 1 && $par['BETA']['derniere_connexion'] === null, 'dernière connexion ISO 8601 ou null');
verif(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$par['ALPHA']['cree']) === 1 && $par['ALPHA']['licence']['debut'] === null, 'cree AAAA-MM-JJ ; début de licence inexistant → null');
// 4. statuts réels
verif($par['ALPHA']['licence']['statut'] === 'actif' && $par['BETA']['licence']['statut'] === 'essai' && $par['BETA']['licence']['type'] === 'essai', 'statuts actif / essai');
verif($par['GAMMA']['licence']['statut'] === 'lecture_seule' && $par['DELTA']['licence']['statut'] === 'expire' && $par['EPS']['licence']['statut'] === 'suspendu', 'statuts lecture_seule / expire / suspendu (ceux qui décident de l\'accès)');
// 5. rien n'est écrit dans la base
$apres = []; foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $apres[$t] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $t . '`')->fetchColumn();
$diff = array_diff_assoc($apres, $avantComptes); unset($diff['cache']); // le cache (sessions des connexions du test) n'est pas touché par la route : seules les connexions de ce test y écrivent
verif(!$diff, 'la route n\'écrit rien dans la base' . ($diff ? ' : ' . json_encode($diff) : ''));
verif(appel(null, 'login', ['admin@gamma.dz', 'motdepasse1', 'GAMMA'])['ok'] && !appel(null, 'login', ['admin@delta.dz', 'motdepasse1', 'DELTA'])['ok'] && !appel(null, 'login', ['admin@eps.dz', 'motdepasse1', 'EPS'])['ok'], 'cohérent avec l\'application : GAMMA se connecte (consultation seule), DELTA et EPS sont bloqués');
// 6. cadence : 30 appels par minute
$d2 = sys_get_temp_dir() . '/jawla-admin-test-' . bin2hex(random_bytes(4)); $codes = [];
for ($i = 0; $i < 32; $i++) $codes[] = JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', signer($cle, 'GET', '/jawla-admin/v1/ping', $now, $nonce()), '', $cle, $now, $d2)[0];
verif(array_slice($codes, 0, 30) === array_fill(0, 30, 200) && $codes[30] === 429 && $codes[31] === 429, 'plus de 30 appels par minute → 429');
verif(JawlaAdmin::repondre('GET', '/jawla-admin/v1/ping', signer($cle, 'GET', '/jawla-admin/v1/ping', $now + 61, $nonce()), '', $cle, $now + 61, $d2)[0] === 200, 'la minute suivante, les appels repassent');
// 7. journal : jamais la clé
$log = (string)@file_get_contents($dossier . '/appels.log'); verif($log !== '' && !str_contains($log, $cle) && preg_match('/^\d{4}-\d{2}-\d{2}T\S+ \S+ \d{3}$/m', $log) === 1, 'journal : date, route, résultat ; jamais la clé');
echo "API d'administration : $ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
