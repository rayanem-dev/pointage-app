<?php
// Sauvegardes (règle commune JawlaDev) : routes signées de l'API d'administration, chiffrement, manifeste, restauration croisée refusée, rotation.
//   SIJIL_CONFIG=/chemin/config-test.php php tests/sauvegardes.php   (la base de TEST est vidée ! la config doit avoir 'mail_capture' => true)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
// la base est vidée : les fichiers de sauvegarde des essais précédents le sont aussi (dossier de données de TEST seulement)
$rac = rtrim((string)conf('data_dir'), '/') . '/sauvegardes'; if (strpos($rac, '/tmp/') === 0 && is_dir($rac)) { $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rac, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST); foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
$dossier = sys_get_temp_dir() . '/jawla-sbk-test-' . bin2hex(random_bytes(4)); $cle = bin2hex(random_bytes(24)); $now = time();
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); $te = appel(null, 'login', ['editeur@t.fr', 'editeurpw1', ''])['data']['token'];
appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SERVICES', 'admin_email' => 'admin@alpha.dz', 'admin_password' => 'motdepasse1', 'statut' => 'actif', 'fin_licence' => '2099-12-31']]);
$ta = appel(null, 'login', ['admin@alpha.dz', 'motdepasse1', 'ALPHA'])['data']['token'];
function api(string $methode, string $route, $corps, ?string $idem, string $cle, int $now, string $dossier, bool $signe = true): array {
    @unlink($dossier . '/cadence'); $chemin = '/jawla-admin/v1/' . $route; $body = $corps === null ? '' : (is_string($corps) ? $corps : json_encode($corps)); $n = bin2hex(random_bytes(16));
    $s = ['HTTPS' => 'on', 'HTTP_X_JD_TIME' => (string)$now, 'HTTP_X_JD_NONCE' => $n, 'HTTP_X_JD_SIG' => $signe ? hash_hmac('sha256', $methode . "\n" . $chemin . "\n" . $now . "\n" . $n . "\n" . hash('sha256', $body), $cle) : str_repeat('a', 64)];
    if ($idem !== null) $s['HTTP_X_JD_IDEM'] = $idem;
    $r = JawlaAdmin::repondre($methode, $chemin, $s, $body, $cle, $now, $dossier); return [$r[0], $r[1] === null ? null : json_decode($r[1], true), $r[1]];
}
$idem = fn() => bin2hex(random_bytes(16));
$metaDe = fn($id) => (function () use ($id) { foreach (Sauvegardes::lister() as $m) if ($m['id'] === $id) return $m; return null; })();

// ---- liste, signature
verif(api('GET', 'sauvegardes', null, null, $cle, $now, $dossier, false)[0] === 401, 'liste : sans signature valide → 401');
[$c, $r] = api('GET', 'sauvegardes', null, null, $cle, $now, $dossier); verif($c === 200 && $r['sauvegardes'] === [] && $r['derniere_ok'] === null && preg_match('/T00:00:00\+01:00$/', (string)$r['prochaine']) === 1, 'liste vide : derniere_ok null, prochaine = minuit heure d\'Alger');
// ---- lancer
$i1 = $idem(); [$c, $r, $brut] = api('POST', 'sauvegarde', ['espace' => 'ALPHA'], $i1, $cle, $now, $dossier);
verif($c === 200 && ($r['ok'] ?? false) && count($r['sauvegardes']) === 1 && $r['sauvegardes'][0]['espace'] === 'ALPHA' && $r['sauvegardes'][0]['type'] === 'auto' && $r['sauvegardes'][0]['portee'] === 'espace', 'POST /sauvegarde ALPHA : une sauvegarde automatique de portée espace');
$idA = $r['sauvegardes'][0]['id'] ?? '';
[$c2, , $brut2] = api('POST', 'sauvegarde', ['espace' => 'ALPHA'], $i1, $cle, $now, $dossier); verif($c2 === 200 && $brut2 === $brut && count(Sauvegardes::lister('ALPHA')) === 1, 'même X-JD-Idem : rien de refait');
verif(api('POST', 'sauvegarde', ['espace' => 'ALPHA'], null, $cle, $now, $dossier)[0] === 400, 'sans X-JD-Idem → 400');
verif(api('POST', 'sauvegarde', ['espace' => 'INCONNU'], $idem(), $cle, $now, $dossier)[0] === 404, 'espace inconnu → 404');
verif(api('POST', 'sauvegarde', ['espace' => 'ALPHA', 'type' => 'avant_restauration'], $idem(), $cle, $now, $dossier)[0] === 400, 'type imposé par la console limité à auto / manuelle');
[$c, $r] = api('POST', 'sauvegarde', ['espace' => 'tous'], $idem(), $cle, $now, $dossier);
$espaces = array_column($r['sauvegardes'] ?? [], 'espace'); sort($espaces); verif($c === 200 && $espaces === ['ADMIN', 'ALPHA'], 'espace « tous » : éditeur et entreprise');
$idE = ''; foreach ($r['sauvegardes'] as $x) if ($x['espace'] === 'ADMIN') { $idE = $x['id']; verif($x['portee'] === 'editeur', 'éditeur : portée editeur'); }
// ---- liste : champs du contrat, aucune donnée métier
[$c, $r, $brut] = api('GET', 'sauvegardes', null, null, $cle, $now, $dossier);
$champs = ['id', 'espace', 'type', 'portee', 'date', 'taille', 'sha256', 'version_app', 'statut', 'garde']; $ok1 = $c === 200 && count($r['sauvegardes']) === 3 && $r['derniere_ok'] !== null;
foreach ($r['sauvegardes'] as $x) foreach ($champs as $k) if (!array_key_exists($k, $x)) $ok1 = false;
verif($ok1, 'liste : champs du contrat, derniere_ok renseignée'); verif(!preg_match('/admin@alpha|editeur@t|password|hash/i', $brut), 'liste : aucune donnée métier ni compte');
verif($r['sauvegardes'][0]['garde'] === 'quotidienne', 'les automatiques récentes sont marquées « quotidienne »');
// ---- chiffrement et contenu
$fichier = Sauvegardes::racine() . '/ALPHA/' . $idA . '.sbk'; $blob = (string)file_get_contents($fichier);
verif(substr($blob, 0, 4) === 'SBK1' && strpos($blob, 'admin@alpha.dz') === false && strpos($blob, 'ALPHA') === false, 'fichier chiffré au repos : rien de lisible');
verif(is_file(Sauvegardes::racine() . '/.htaccess') && strpos((string)file_get_contents(Sauvegardes::racine() . '/.htaccess'), 'denied') !== false, 'dossier fermé au web');
$rf = new ReflectionMethod('Sauvegardes', 'dechiffrer'); $rf->setAccessible(true); $p = json_decode($rf->invoke(null, $blob), true); $cont = json_decode($p['contenu'], true);
verif($p['manifest']['application'] === 'sijil' && $p['manifest']['espace'] === 'ALPHA' && $p['manifest']['portee'] === 'espace' && isset($p['manifest']['version_app'], $p['manifest']['version_schema'], $p['manifest']['date']) && $p['manifest']['sha256'] === hash('sha256', $p['contenu']), 'manifeste : application, espace, portée, versions, date, SHA-256');
verif(!isset($cont['tables']['Clients']) && !isset($cont['tables']['Prospects']) && isset($cont['tables']['Agents']), 'annuaire des clients jamais dans une sauvegarde');
// ---- téléchargement : lien à usage unique
[$c, $r] = api('GET', 'sauvegardes/' . $idA . '/fichier', null, null, $cle, $now, $dossier);
verif($c === 200 && preg_match('#/jawla-admin/v1/telechargement/[a-f0-9]{32}$#', (string)($r['url'] ?? '')) === 1 && ($r['expire_le'] ?? '') !== '', 'GET /sauvegardes/<id>/fichier : lien signé');
$tok = substr((string)$r['url'], -32); $f = Sauvegardes::fichierParJeton($tok, $now);
verif($f !== null && $f['octets'] === $blob && hash('sha256', $f['octets']) === $f['sha256'], 'le lien donne le fichier (empreinte exacte)');
verif(Sauvegardes::fichierParJeton($tok, $now) === null, 'le lien ne sert qu\'une fois');
[, $r] = api('GET', 'sauvegardes/' . $idA . '/fichier', null, null, $cle, $now, $dossier); verif(Sauvegardes::fichierParJeton(substr((string)$r['url'], -32), $now + 400) === null, 'le lien expire au bout de quelques minutes');
verif(api('GET', 'sauvegardes/S20260101000000aaaaaaaa/fichier', null, null, $cle, $now, $dossier)[0] === 404, 'fichier d\'une sauvegarde inconnue → 404');
verif(Sauvegardes::fichierParJeton(str_repeat('a', 32), $now) === null, 'jeton inconnu : rien');
// ---- restauration : garde-fous
$post = fn($b) => api('POST', 'restauration', $b, $idem(), $cle, $now, $dossier);
verif($post(['id' => $idA, 'espace' => 'ADMIN', 'confirme' => 'éditeur'])[0] === 409, 'fichier d\'entreprise vers l\'espace éditeur : refusé (409)');
verif($post(['id' => $idE, 'espace' => 'ALPHA', 'confirme' => 'ALPHA SERVICES'])[0] === 409, 'fichier de l\'éditeur vers une entreprise : refusé (409)');
verif($post(['id' => $idA, 'espace' => 'ALPHA', 'confirme' => 'autre chose'])[0] === 400, 'nom de l\'espace mal retapé : refusé (400)');
verif($post(['id' => 'S20260101000000aaaaaaaa', 'espace' => 'ALPHA', 'confirme' => 'ALPHA'])[0] === 404, 'sauvegarde inconnue : 404');
verif($post(['id' => $idA, 'espace' => 'tous', 'confirme' => 'ALPHA'])[0] === 400, 'jamais « tous » en une seule restauration');
// modification après la sauvegarde, puis restauration normale
$avantNb = count(Store::withPrefixe('c_alpha_', fn() => Agents::list()));
appel($ta, 'agentCreate', [['nom' => 'AJOUTE', 'email' => 'ajoute@alpha.dz', 'role' => 'client', 'password' => 'ajoute12345']]);
verif(count(Store::withPrefixe('c_alpha_', fn() => Agents::list())) === $avantNb + 1, 'données modifiées depuis la sauvegarde');
[$c, $r] = $post(['id' => $idA, 'espace' => 'ALPHA', 'confirme' => ' alpha services ']);
verif($c === 200 && ($r['restauration']['espace'] ?? '') === 'ALPHA' && preg_match('/^S\d{14}[a-f0-9]{8}$/', (string)($r['restauration']['avant'] ?? '')) === 1, 'restauration normale : 200 avec la sauvegarde « avant »');
Store::reset(); verif(count(Store::withPrefixe('c_alpha_', fn() => Agents::list())) === $avantNb, 'les données reviennent à l\'état de la sauvegarde');
$avantM = $metaDe($r['restauration']['avant'] ?? ''); verif($avantM && $avantM['type'] === 'avant_restauration' && $avantM['espace'] === 'ALPHA', 'sauvegarde « avant_restauration » créée juste avant');
verif(in_array('restauration', array_column(Sauvegardes::journal('ALPHA'), 'action'), true), 'journal : restauration inscrite');
// schéma plus récent / fichier altéré
$cr = new ReflectionMethod('Sauvegardes', 'chiffrer'); $cr->setAccessible(true);
$mkFaux = function (array $manif) use ($cr) { $contenu = json_encode(['tables' => [], 'pointage' => []]); $manif = array_merge(['application' => 'sijil', 'espace' => 'ALPHA', 'portee' => 'espace', 'version_app' => '9', 'version_schema' => 1, 'date' => gmdate('Y-m-d\TH:i:s\Z'), 'sha256' => hash('sha256', $contenu)], $manif);
    $blob = $cr->invoke(null, json_encode(['manifest' => $manif, 'contenu' => $contenu])); $id = 'S' . gmdate('YmdHis') . bin2hex(random_bytes(4)); $d = Sauvegardes::racine() . '/ALPHA';
    file_put_contents("$d/$id.sbk", $blob); file_put_contents("$d/$id.json", json_encode(['id' => $id, 'espace' => 'ALPHA', 'type' => 'manuelle', 'portee' => 'espace', 'date' => gmdate('Y-m-d\TH:i:s\Z'), 'taille' => strlen($blob), 'sha256' => $manif['sha256'], 'sha256_fichier' => hash('sha256', $blob), 'version_app' => '9', 'statut' => 'ok', 'par' => ''])); return $id; };
verif($post(['id' => $mkFaux(['version_schema' => 99]), 'espace' => 'ALPHA', 'confirme' => 'ALPHA'])[0] === 422, 'schéma plus récent que l\'application : refusé (422)');
verif($post(['id' => $mkFaux(['espace' => 'ADMIN']), 'espace' => 'ALPHA', 'confirme' => 'ALPHA'])[0] === 409, 'manifeste d\'un autre espace (nom de fichier trompeur) : refusé (409)');
verif($post(['id' => $mkFaux(['application' => 'autre']), 'espace' => 'ALPHA', 'confirme' => 'ALPHA'])[0] === 409, 'manifeste d\'une autre application : refusé (409)');
$idX = $mkFaux([]); file_put_contents(Sauvegardes::racine() . '/ALPHA/' . $idX . '.sbk', 'X', FILE_APPEND); verif($post(['id' => $idX, 'espace' => 'ALPHA', 'confirme' => 'ALPHA'])[0] === 409, 'fichier altéré : refusé');
// ---- rotation : 7 quotidiennes + dernière de chaque mois (12 mois), avant_restauration 30 jours, 10 manuelles
$d = Sauvegardes::racine() . '/ALPHA'; foreach (glob($d . '/S*') ?: [] as $f) @unlink($f);
$fab = function (string $type, int $joursAvant) use ($d, $now) { $dt = gmdate('Y-m-d\TH:i:s\Z', $now - $joursAvant * 86400); $id = 'S' . gmdate('YmdHis', $now - $joursAvant * 86400) . bin2hex(random_bytes(4)); file_put_contents("$d/$id.sbk", 'x'); file_put_contents("$d/$id.json", json_encode(['id' => $id, 'espace' => 'ALPHA', 'type' => $type, 'portee' => 'espace', 'date' => $dt, 'taille' => 1, 'sha256' => 'x', 'sha256_fichier' => 'x', 'version_app' => '1', 'statut' => 'ok', 'par' => ''])); return $id; };
for ($j = 0; $j < 400; $j += 2) $fab('auto', $j); for ($j = 0; $j < 14; $j++) $fab('manuelle', $j); $vieux = $fab('avant_restauration', 40); $recent = $fab('avant_restauration', 5);
Sauvegardes::rotation('ALPHA', $now);
$res = []; foreach (Sauvegardes::lister('ALPHA') as $m) $res[$m['type']][] = $m;
$quot = count(array_filter($res['auto'], fn($m) => $m['garde'] === 'quotidienne')); $mens = count(array_filter($res['auto'], fn($m) => $m['garde'] === 'mensuelle'));
verif($quot === 7 && $mens >= 10 && $mens <= 12 && count($res['auto']) === $quot + $mens, 'rotation : 7 quotidiennes + une par mois, 12 mois au plus (' . $quot . ' + ' . $mens . ')');
verif(count($res['manuelle']) === 10, 'rotation : 10 manuelles gardées'); verif(!is_file("$d/$vieux.sbk") && is_file("$d/$recent.sbk"), 'rotation : « avant restauration » gardée 30 jours puis supprimée');
verif(!in_array('quotidienne', array_column(array_filter($res['manuelle'] ?? [], fn($m) => true), 'garde'), true), 'les manuelles ne comptent pas dans les 7');
echo "sauvegardes : $ok OK, $ko échec(s)\n"; exit($ko ? 1 : 0);
