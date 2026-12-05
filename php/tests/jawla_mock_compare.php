<?php
// Compare l'API de Sijil au serveur d'exemple de la vitrine (docs/exemples/app-admin-mock.php, copié ici sans modification) : mêmes requêtes signées, mêmes codes HTTP et même forme de réponse.
//   SIJIL_CONFIG=/chemin/config-test.php php tests/jawla_mock_compare.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); $te = Rpc::call(null, 'login', ['editeur@t.fr', 'editeurpw1', ''])['data']['token'];
Rpc::call($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA', 'admin_email' => 'a@alpha.dz', 'admin_password' => 'motdepasse1', 'statut' => 'actif', 'fin_licence' => '2099-12-31']]);
$cle = bin2hex(random_bytes(24)); $php = PHP_BINARY; $ok = 0; $ko = 0; $procs = [];
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECART : $quoi\n"); } }
function lancer(string $cmd, array $env) { global $procs; $p = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, __DIR__, array_merge($_ENV, getenv(), $env)); $procs[] = $p; return $p; }
$cfg = getenv('SIJIL_CONFIG'); $data = sys_get_temp_dir() . '/jawla-cmp-' . bin2hex(random_bytes(3)); @mkdir($data);
@exec('pkill -f "127.0.0.1:812[56]" 2>/dev/null'); usleep(500000);   // pas de serveur d'un essai précédent resté en route
lancer("exec $php -S 127.0.0.1:8125 app-admin-mock.php", ['JD_SECRET' => $cle]);
lancer("exec $php -S 127.0.0.1:8126 -t ../public jawla_router.php", ['JAWLA_ADMIN_KEY' => $cle, 'SIJIL_CONFIG' => $cfg]);
usleep(1500000);
function http(int $port, string $methode, string $chemin, ?string $corps, ?string $idem, string $cle, array $o = []): array {
    $corps = $corps ?? ''; $t = $o['t'] ?? time(); $n = $o['nonce'] ?? bin2hex(random_bytes(16));
    $sig = $o['sig'] ?? hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $corps), $cle);
    $h = ["X-JD-Time: $t", "X-JD-Nonce: $n", "X-JD-Sig: $sig", 'X-Forwarded-Proto: https', 'Content-Type: application/json']; if ($idem !== null) $h[] = "X-JD-Idem: $idem";
    $ctx = stream_context_create(['http' => ['method' => $methode, 'header' => implode("\r\n", $h), 'content' => $corps, 'ignore_errors' => true, 'timeout' => 20]]);
    $b = @file_get_contents("http://127.0.0.1:$port$chemin", false, $ctx); $code = 0; foreach ($http_response_header ?? [] as $l) if (preg_match('#^HTTP/\S+ (\d{3})#', $l, $m)) $code = (int)$m[1];
    return [$code, json_decode((string)$b, true), (string)$b, $http_response_header ?? []];
}
$idem = fn() => bin2hex(random_bytes(16)); $P = '/jawla-admin/v1/';
$res = [];
foreach ([8125 => 'mock', 8126 => 'sijil'] as $port => $nom) {
    $r = []; $r['ping'] = http($port, 'GET', $P . 'ping', null, null, $cle);
    $r['clients'] = http($port, 'GET', $P . 'clients', null, null, $cle);
    $r['eval_ok'] = http($port, 'POST', $P . 'evaluation', json_encode(['nom' => 'École Test', 'contact_email' => 'dir@ecole.dz', 'jours' => 14]), $idem(), $cle);
    $new = $r['eval_ok'][1]['client']['id'] ?? '';
    $r['eval_jours0'] = http($port, 'POST', $P . 'evaluation', json_encode(['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 0]), $idem(), $cle);
    $r['eval_mail'] = http($port, 'POST', $P . 'evaluation', json_encode(['nom' => 'X', 'contact_email' => 'xx', 'jours' => 5]), $idem(), $cle);
    $r['eval_sans_idem'] = http($port, 'POST', $P . 'evaluation', json_encode(['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 5]), null, $cle);
    $r['eval_corps'] = http($port, 'POST', $P . 'evaluation', 'pas json', $idem(), $cle);
    $r['licence_404'] = http($port, 'POST', $P . 'licence', json_encode(['id' => 'INCONNU', 'action' => 'suspendre']), $idem(), $cle);
    $r['action_inconnue'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'danser']), $idem(), $cle);
    $i = $idem(); $r['prolonger'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'prolonger', 'jours' => 10]), $i, $cle); $r['prolonger_idem'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'prolonger', 'jours' => 10]), $i, $cle);
    $r['fin'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'fin', 'date' => '2031-05-01']), $idem(), $cle);
    $r['suspendre'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'suspendre']), $idem(), $cle);
    $r['reactiver'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'reactiver']), $idem(), $cle);
    $r['convertir'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2031-06-30', 'limite_utilisateurs' => 25]), $idem(), $cle);
    $r['convertir_payant'] = http($port, 'POST', $P . 'licence', json_encode(['id' => $new, 'action' => 'convertir', 'type' => 'mensuel', 'fin' => '2031-06-30']), $idem(), $cle);
    $r['sig_fausse'] = http($port, 'GET', $P . 'clients', null, null, $cle, ['sig' => str_repeat('0', 64)]);
    $r['heure'] = http($port, 'GET', $P . 'clients', null, null, $cle, ['t' => time() - 300]);
    $nn = bin2hex(random_bytes(16)); http($port, 'GET', $P . 'ping', null, null, $cle, ['nonce' => $nn]); $r['rejeu'] = http($port, 'GET', $P . 'ping', null, null, $cle, ['nonce' => $nn]);
    $res[$nom] = $r;
}
if (getenv('JAWLA_DEBUG')) foreach ($res['sijil'] as $k => $x) fwrite(STDERR, "$k mock=" . $res['mock'][$k][0] . ' sijil=' . $x[0] . ' ' . substr($x[2], 0, 140) . "\n");
foreach (array_keys($res['mock']) as $k) {
    [$cm, $bm] = [$res['mock'][$k][0], $res['mock'][$k][1]]; [$cs, $bs] = [$res['sijil'][$k][0], $res['sijil'][$k][1]];
    verif($cm === $cs, "$k : code HTTP mock=$cm sijil=$cs");
    if ($cm === 200 && is_array($bm) && is_array($bs)) {
        verif(($bm['ok'] ?? null) === ($bs['ok'] ?? null), "$k : champ ok");
        if (isset($bm['client'])) { $km = array_keys($bm['client']); $ks = array_keys($bs['client'] ?? []); foreach ($km as $f) verif(in_array($f, $ks, true), "$k : champ client « $f » présent chez Sijil"); foreach (['type', 'debut', 'fin', 'statut'] as $f) verif(array_key_exists($f, $bs['client']['licence'] ?? []), "$k : licence.$f présent"); }
    }
    if ($cm >= 400 && is_array($bm) && is_array($bs) && $cm !== 401) verif(($bm['ok'] ?? null) === false && ($bs['ok'] ?? null) === false && isset($bs['err']), "$k : corps d'erreur {ok:false, err}");
}
verif($res['sijil']['prolonger'][2] === $res['sijil']['prolonger_idem'][2], 'Sijil : même X-JD-Idem → exactement la même réponse');
verif($res['mock']['prolonger'][2] === $res['mock']['prolonger_idem'][2], 'mock : même X-JD-Idem → même réponse (référence)');
verif(($res['sijil']['convertir'][1]['client']['licence']['type'] ?? '') === 'annuel' && ($res['sijil']['convertir'][1]['client']['limite_utilisateurs'] ?? 0) === 25, 'Sijil : conversion appliquée');
verif(!preg_match('/mot.?de.?passe|password|hash/i', $res['sijil']['eval_ok'][2]), 'Sijil : aucun mot de passe dans la réponse d\'évaluation');
verif(!isset($res['sijil']['ping'][1]['err']) && ($res['sijil']['ping'][1]['api'] ?? 0) === 1 && ($res['sijil']['ping'][1]['app'] ?? '') === 'sijil', 'ping : api 1, app sijil');
foreach ($res['sijil'] as $k => $x) { $h = strtolower(implode("\n", $x[3] ?? [])); verif(!str_contains($h, 'access-control-allow') && (str_contains($h, 'cache-control: no-store') || $x[0] === 0), "$k : pas de CORS, Cache-Control: no-store"); }
foreach ($procs as $p) { proc_terminate($p); proc_close($p); }
echo "Comparaison avec le serveur d'exemple de la vitrine : $ok points identiques, $ko écart(s)\n"; exit($ko ? 1 : 0);
