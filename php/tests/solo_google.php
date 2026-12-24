<?php
// Sijil Solo : connexion facultative avec Google (jeton d'identité vérifié côté serveur ; certificats simulés par une clé de test).
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_google.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
$b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$cle = openssl_pkey_new(['private_key_bits' => 2048]); $pub = openssl_pkey_get_details($cle)['key'];
$autre = openssl_pkey_new(['private_key_bits' => 2048]);
SoloGoogle::$certs = fn() => ['kid1' => $pub];
$CID = '123456789-abcdef.apps.googleusercontent.com';
$jwt = function (array $c, $pk = null, string $kid = 'kid1') use ($b64, $cle) { $h = $b64(json_encode(['alg' => 'RS256', 'kid' => $kid, 'typ' => 'JWT'])); $p = $b64(json_encode($c)); openssl_sign("$h.$p", $sig, $pk ?? $cle, OPENSSL_ALGO_SHA256); return "$h.$p." . $b64($sig); };
$claims = fn(string $email, string $nonce, array $plus = []) => $plus + ['iss' => 'https://accounts.google.com', 'aud' => '123456789-abcdef.apps.googleusercontent.com', 'exp' => time() + 3000, 'iat' => time() - 10, 'email' => $email, 'email_verified' => true, 'nonce' => $nonce];
$dir = sys_get_temp_dir() . '/sijil_solo_g_' . getmypid(); $GLOBALS['SIJIL_CONFIG']['data_dir'] = $dir; @mkdir($dir, 0750, true);
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'ALPHA');
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];
$nonce = function () { $d = donnees(appel(null, 'soloGoogleDebut'), 'début'); return $d['nonce'] ?? ''; };

// 1. non réglé : pas de bouton, pas de connexion
verif(donnees(appel(null, 'soloGoogleDebut'), 'début sans id') === ['client_id' => ''], 'identifiant client absent : aucun bouton Google');
verif(!appel(null, 'soloGoogle', ['x.y.z', 'n'])['ok'], 'identifiant client absent : connexion refusée');
// 2. réglage par l'éditeur
verif(!appel($ta, 'soloGoogleSave', [$CID])['ok'], 'réservé à l\'éditeur');
verif(!appel($te, 'soloGoogleSave', ['pas un identifiant'])['ok'], 'identifiant invalide refusé');
$r = donnees(appel($te, 'soloGoogleSave', [$CID]), 'enregistrement'); verif($r['google_client_id'] === $CID, 'identifiant client enregistré et affiché dans la carte');
$d = donnees(appel(null, 'soloGoogleDebut'), 'début'); verif($d['client_id'] === $CID && strlen($d['nonce']) === 32, 'identifiant et nonce renvoyés au bouton Google');
// 3. connexion valide : adresse libre → session solo
$n = $nonce(); $r = donnees(appel(null, 'soloGoogle', [$jwt($claims('Libre@Gmail.com', $n)), $n]), 'connexion');
verif($r['etat'] === 'solo' && strlen($r['token']) === 64 && $r['user']['email'] === 'libre@gmail.com' && $r['user']['role'] === 'solo', 'jeton valide : session solo ouverte (adresse en minuscules)');
verif(appel($r['token'], 'soloMoi')['ok'], 'la session ouverte par Google fonctionne');
// 4. rejets
$cas = [
 'signature d\'une autre clé' => fn($n) => $jwt($claims('a@gmail.com', $n), $autre),
 'kid inconnu' => fn($n) => $jwt($claims('a@gmail.com', $n), null, 'zzz'),
 'audience étrangère' => fn($n) => $jwt($claims('a@gmail.com', $n, ['aud' => '999-x.apps.googleusercontent.com'])),
 'émetteur étranger' => fn($n) => $jwt($claims('a@gmail.com', $n, ['iss' => 'https://evil.example'])),
 'jeton expiré' => fn($n) => $jwt($claims('a@gmail.com', $n, ['exp' => time() - 5])),
 'adresse non vérifiée' => fn($n) => $jwt($claims('a@gmail.com', $n, ['email_verified' => false])),
 'nonce différent' => fn($n) => $jwt($claims('a@gmail.com', 'autrenonce')),
 'sans adresse' => fn($n) => $jwt($claims('', $n)),
];
foreach ($cas as $nom => $f) { $n = $nonce(); $x = appel(null, 'soloGoogle', [$f($n), $n]); verif(!$x['ok'], "refusé : $nom"); }
verif(!appel(null, 'soloGoogle', ['n\'importe quoi', 'n'])['ok'] && !appel(null, 'soloGoogle', ['', ''])['ok'], 'jeton mal formé refusé');
$jt = $jwt(['alg' => 'none'] + $claims('a@gmail.com', 'n')); verif(!appel(null, 'soloGoogle', [$jt, 'n'])['ok'], 'jeton sans signature refusé');
// 5. rejeu : le nonce ne sert qu'une fois
$n = $nonce(); $j = $jwt($claims('rejeu@gmail.com', $n)); verif(appel(null, 'soloGoogle', [$j, $n])['ok'], 'première utilisation acceptée');
$x = appel(null, 'soloGoogle', [$j, $n]); verif(!$x['ok'], 'le même jeton rejoué est refusé');
$x = appel(null, 'soloGoogle', [$jwt($claims('rejeu@gmail.com', 'inventé')), 'inventé']); verif(!$x['ok'], 'nonce jamais délivré refusé');
// 6. adresse d'une entreprise : orientation, jamais de session solo
$n = $nonce(); $x = donnees(appel(null, 'soloGoogle', [$jwt($claims('admin@alpha.fr', $n)), $n]), 'adresse entreprise');
verif($x['etat'] === 'entreprise' && $x['code'] === 'ALPHA' && !isset($x['token']), 'adresse d\'une entreprise : orientée vers elle, sans session');
verif((int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = 'admin@alpha.fr'")->fetchColumn() === 0, 'aucun compte solo créé pour une adresse d\'entreprise');
// 7. fermeture et limites
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = false; $n = 'x'; verif(!appel(null, 'soloGoogle', [$jwt($claims('b@gmail.com', $n)), $n])['ok'] && donnees(appel(null, 'soloGoogleDebut'), 'début fermé') === ['client_id' => ''], 'solo fermé : ni bouton ni connexion'); $GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
for ($i = 0; $i < 25; $i++) $x = appel(null, 'soloGoogle', ['a.b.c', 'n']); verif(!$x['ok'] && stripos($x['error'], 'tentatives') !== false, 'tentatives limitées (20 par heure et par adresse IP)');
// 8. réseau : sans certificats disponibles, message clair (jamais une connexion acceptée)
$pdo->exec("DELETE FROM cache WHERE k LIKE 'SG%'"); SoloGoogle::$certs = function () { throw httpErr('Connexion Google momentanément indisponible : utilisez le lien envoyé par e-mail'); };
$n = $nonce(); $x = appel(null, 'soloGoogle', [$jwt($claims('c@gmail.com', $n)), $n]); verif(!$x['ok'] && stripos($x['error'], 'indisponible') !== false, 'certificats Google injoignables : refusé avec un message clair');
echo "Sijil Solo, Google : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
