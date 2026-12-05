<?php
// API d'administration JawlaDev, actions v2 (évaluation, licence) : idempotence, codes d'erreur, un seul client, aucune suppression, e-mail d'invitation sans mot de passe, journal.
//   SIJIL_CONFIG=/chemin/config-test.php php tests/jawla_admin_actions.php   (la base de TEST est vidée ! la config doit avoir 'mail_capture' => true)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
$dossier = sys_get_temp_dir() . '/jawla-act-test-' . bin2hex(random_bytes(4)); $cle = bin2hex(random_bytes(24)); $now = time();
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); $te = appel(null, 'login', ['editeur@t.fr', 'editeurpw1', ''])['data']['token'];
appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SERVICES', 'admin_email' => 'admin@alpha.dz', 'admin_password' => 'motdepasse1', 'statut' => 'actif', 'fin_licence' => '2099-12-31']]);
$nonce = fn() => bin2hex(random_bytes(16)); $idem = fn() => bin2hex(random_bytes(16));
function post(string $route, $corps, ?string $idem, string $cle, int $now, string $dossier, ?string $methode = 'POST', bool $sigOk = true): array {
    @unlink($dossier . '/cadence');   // la limite de 30 appels / minute est testée dans jawla_admin.php : ici le compteur repart de zéro à chaque appel
    $chemin = '/jawla-admin/v1/' . $route; $body = is_string($corps) ? $corps : json_encode($corps); $n = bin2hex(random_bytes(16));
    $s = ['HTTPS' => 'on', 'HTTP_X_JD_TIME' => (string)$now, 'HTTP_X_JD_NONCE' => $n, 'HTTP_X_JD_SIG' => $sigOk ? hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $now . "\n" . $n . "\n" . hash('sha256', $body), $cle) : str_repeat('a', 64)];
    if ($idem !== null) $s['HTTP_X_JD_IDEM'] = $idem;
    $r = JawlaAdmin::repondre($methode, $chemin, $s, $body, $cle, $now, $dossier); return [$r[0], $r[1] === null ? null : json_decode($r[1], true), $r[1]];
}
$liste = function () use ($cle, $now, $dossier) { @unlink($dossier . '/cadence'); $n = bin2hex(random_bytes(16)); $s = ['HTTPS' => 'on', 'HTTP_X_JD_TIME' => (string)$now, 'HTTP_X_JD_NONCE' => $n, 'HTTP_X_JD_SIG' => hash_hmac('sha256', "GET\n/jawla-admin/v1/clients\n$now\n$n\n" . hash('sha256', ''), $cle)];
    $r = JawlaAdmin::repondre('GET', '/jawla-admin/v1/clients', $s, '', $cle, $now, $dossier); $o = []; foreach (json_decode((string)$r[1], true)['clients'] ?? [] as $c) $o[$c['id']] = $c; return $o; };
// ---- évaluation
Mail::$sent = []; $i1 = $idem(); [$c, $r, $brut] = post('evaluation', ['nom' => 'École Les Oliviers', 'contact_email' => 'Directeur@Oliviers.dz', 'jours' => 14], $i1, $cle, $now, $dossier);
verif($c === 200 && ($r['ok'] ?? false) === true && ($r['client']['licence']['type'] ?? '') === 'essai' && ($r['client']['licence']['statut'] ?? '') === 'essai', 'évaluation : espace créé, licence essai');
$id = (string)($r['client']['id'] ?? ''); verif(preg_match('/^[A-Z0-9][A-Z0-9_-]{1,19}$/', $id) === 1 && $id === 'ECOLELESOLIV', 'code dérivé du nom : ' . $id);
verif(($r['client']['licence']['fin'] ?? '') === date('Y-m-d', $now + 14 * 86400) && ($r['client']['licence']['debut'] ?? '') === date('Y-m-d', $now) && ($r['client']['contact_email'] ?? '') === 'directeur@oliviers.dz', 'fin = aujourd\'hui + jours, début, contact');
verif(!preg_match('/passw|mot de passe|motdepasse|hash/i', $brut), 'jamais de mot de passe dans la réponse');
verif(count(Mail::$sent) === 1 && Mail::$sent[0]['to'] === 'directeur@oliviers.dz' && str_contains(Mail::$sent[0]['body'], '?c=' . $id . '&mdp=1') && !preg_match('/mot de passe provisoire/i', Mail::$sent[0]['body']), 'e-mail d\'invitation envoyé : lien pour choisir le mot de passe, aucun mot de passe');
verif(($r['invitation'] ?? '') === 'envoyee', 'invitation envoyée');
// le gérant choisit son mot de passe par « mot de passe oublié » (rien n'a jamais été envoyé)
Mail::$sent = []; appel(null, 'passwordForgot', ['directeur@oliviers.dz', $id]);
verif(count(Mail::$sent) === 1 && preg_match('/\b(\d{6})\b/', Mail::$sent[0]['body'], $m) === 1, 'le gérant reçoit un code pour choisir son mot de passe');
if (!empty($m[1])) { $res = appel(null, 'passwordReset', ['directeur@oliviers.dz', $m[1], 'MonNouveauMdp1', $id]); verif(($res['ok'] ?? false) && appel(null, 'login', ['directeur@oliviers.dz', 'MonNouveauMdp1', $id])['ok'], 'mot de passe choisi, connexion possible'); }
// idempotence
$avant = count($liste()); Mail::$sent = []; [$c2, $r2, $brut2] = post('evaluation', ['nom' => 'École Les Oliviers', 'contact_email' => 'Directeur@Oliviers.dz', 'jours' => 14], $i1, $cle, $now, $dossier);
verif($c2 === 200 && $brut2 === $brut && count($liste()) === $avant && !Mail::$sent, 'même X-JD-Idem : même résultat, rien n\'est refait (ni client ni e-mail en double)');
// refus
verif(post('evaluation', ['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 14], null, $cle, $now, $dossier)[0] === 400, 'sans X-JD-Idem → 400');
verif(post('evaluation', ['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 14], 'zz', $cle, $now, $dossier)[0] === 400, 'X-JD-Idem mal formé → 400');
verif(post('evaluation', 'pas du json', $idem(), $cle, $now, $dossier)[0] === 400, 'corps non JSON → 400');
foreach ([['jours' => 0], ['jours' => 61], ['jours' => 'abc'], ['contact_email' => 'pas-un-mail'], ['nom' => '']] as $mauv) verif(post('evaluation', $mauv + ['nom' => 'Y', 'contact_email' => 'y@z.dz', 'jours' => 5], $idem(), $cle, $now, $dossier)[0] === 422, 'valeur refusée → 422 ' . json_encode($mauv));
verif(post('evaluation', ['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 5], $idem(), $cle, $now, $dossier, 'POST', false)[0] === 401 && post('evaluation', ['nom' => 'X', 'contact_email' => 'a@b.dz', 'jours' => 5], $idem(), $cle, $now, $dossier, 'GET')[0] === 405, 'mauvaise signature → 401 ; GET sur une action → 405');
$ai = $idem(); post('evaluation', ['nom' => 'Z', 'contact_email' => 'z@z.dz', 'jours' => 0], $ai, $cle, $now, $dossier); verif(post('evaluation', ['nom' => 'Zed', 'contact_email' => 'z@z.dz', 'jours' => 3], $ai, $cle, $now, $dossier)[0] === 200, 'un échec n\'est pas mémorisé : le même identifiant peut être rejoué corrigé');
// ---- licence
$licence = fn(array $b, ?string $i = null) => post('licence', $b, $i ?? $idem(), $cle, $now, $dossier);
$avantAutres = $liste(); $nbClients = count($avantAutres);
[$c, $r] = $licence(['id' => $id, 'action' => 'prolonger', 'jours' => 10]); verif($c === 200 && $r['client']['licence']['fin'] === date('Y-m-d', $now + 24 * 86400), 'prolonger : fin repoussée de 10 jours');
[$c, $r] = $licence(['id' => $id, 'action' => 'fin', 'date' => '2030-01-31']); verif($c === 200 && $r['client']['licence']['fin'] === '2030-01-31', 'fin : date fixée');
verif($licence(['id' => $id, 'action' => 'fin', 'date' => '2030-02-31'])[0] === 422 && $licence(['id' => $id, 'action' => 'prolonger', 'jours' => 0])[0] === 422 && $licence(['id' => $id, 'action' => 'inconnue'])[0] === 422, 'valeurs refusées → 422 (date impossible, jours 0, action inconnue)');
verif($licence(['id' => 'INCONNU', 'action' => 'suspendre'])[0] === 404 && $licence(['id' => 'ADMIN', 'action' => 'suspendre'])[0] === 404 && $licence(['id' => 'DEMO', 'action' => 'suspendre'])[0] === 404, 'client inconnu, espace éditeur, démo → 404');
verif($licence(['id' => $id])[0] === 400 && $licence(['action' => 'suspendre'])[0] === 400, 'id ou action manquant → 400');
verif(appel(null, 'login', ['directeur@oliviers.dz', 'MonNouveauMdp1', $id])['ok'], 'avant : le gérant se connecte');
[$c, $r] = $licence(['id' => $id, 'action' => 'suspendre']); verif($c === 200 && $r['client']['licence']['statut'] === 'suspendu' && !appel(null, 'login', ['directeur@oliviers.dz', 'MonNouveauMdp1', $id])['ok'], 'suspendre : accès bloqué (statut réel)');
verif($licence(['id' => $id, 'action' => 'suspendre'])[0] === 409, 'suspendre un client déjà suspendu → 409');
[$c, $r] = $licence(['id' => $id, 'action' => 'reactiver']); verif($c === 200 && $r['client']['licence']['statut'] === 'essai' && appel(null, 'login', ['directeur@oliviers.dz', 'MonNouveauMdp1', $id])['ok'], 'réactiver : retour à l\'état d\'avant (essai), accès rétabli');
verif($licence(['id' => $id, 'action' => 'reactiver'])[0] === 409, 'réactiver un client non suspendu → 409');
verif($licence(['id' => $id, 'action' => 'convertir', 'type' => 'trimestriel', 'fin' => '2030-01-01'])[0] === 422 && $licence(['id' => $id, 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2001-01-01'])[0] === 422 && $licence(['id' => $id, 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2030-01-01', 'limite_utilisateurs' => 0])[0] === 422, 'convertir : type, date passée ou limite refusés → 422');
[$c, $r] = $licence(['id' => $id, 'action' => 'convertir', 'type' => 'annuel', 'fin' => '2030-06-30', 'limite_utilisateurs' => 25]);
verif($c === 200 && $r['client']['licence']['type'] === 'annuel' && $r['client']['licence']['statut'] === 'actif' && $r['client']['licence']['fin'] === '2030-06-30' && $r['client']['limite_utilisateurs'] === 25 && $r['client']['licence']['debut'] === date('Y-m-d', $now), 'convertir : licence annuelle active, fin, limite, début');
verif($licence(['id' => $id, 'action' => 'convertir', 'type' => 'mensuel', 'fin' => '2030-06-30'])[0] === 409, 'convertir un client déjà payant → 409');
$ip = $idem(); [, $p1, $b1] = $licence(['id' => $id, 'action' => 'prolonger', 'jours' => 5], $ip); [, $p2, $b2] = $licence(['id' => $id, 'action' => 'prolonger', 'jours' => 5], $ip);
verif($b1 === $b2 && $p1['client']['licence']['fin'] === date('Y-m-d', strtotime('2030-06-30 +5 days')), 'prolonger rejoué (même X-JD-Idem) : une seule prolongation');
// une action ne touche qu'un client ; aucune suppression ; super admin intact
$apres = $liste(); $autres = true; foreach ($avantAutres as $k => $v) if ($k !== $id && ($apres[$k] ?? null) !== $v) $autres = false;
verif($autres && count($apres) === $nbClients, 'seul le client visé change ; aucun client supprimé');
foreach ([['editeur@t.fr', 'editeurpw1', 'ADMIN'], ['admin@alpha.dz', 'motdepasse1', 'ALPHA']] as $cr) { $rr = appel(null, 'login', $cr); verif($rr['ok'], 'connexion de ' . $cr[0] . ' (' . ($cr[2] ?: 'sans code') . ') comme avant' . ($rr['ok'] ? '' : ' : ' . $rr['error'])); }
$n = $pdo->query("SELECT COUNT(*) FROM clients WHERE code='ADMIN' OR classeur_id=''")->fetchColumn(); verif((int)$n <= 1, 'l\'espace principal reste unique et intact');
// journal
$log = (string)@file_get_contents($dossier . '/actions.log'); verif(preg_match('/^\d{4}-\d{2}-\d{2}T\S+Z evaluation ' . $id . ' ' . $i1 . '$/m', $log) === 1 && preg_match('/ suspendre ' . $id . ' [a-f0-9]{32}$/m', $log) === 1 && !str_contains($log, $cle), 'journal des actions : date, action, client, idem ; jamais la clé');
verif(substr_count($log, ' evaluation ' . $id . ' ' . $i1) === 1, 'une action rejouée n\'est journalisée qu\'une fois');
echo "Actions d'administration : $ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
