<?php
// Sijil Solo, étape 2 : confirmation de l'adresse par lien à usage unique (fermé tant que solo_actif n'est pas vrai).
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_acces.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
function jeton(): string { foreach (array_reverse(Mail::$sent) as $m) if (preg_match('#\?solo=([a-f0-9]{48})#', (string)($m['body'] ?? ''), $x)) return $x[1]; return ''; }

Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$te = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur')['token'];
donnees(appel($te, 'clientCreate', [['code' => 'ALPHA', 'nom' => 'ALPHA SARL', 'admin_email' => 'admin@alpha.fr', 'admin_password' => 'motdepasse1']]), 'création ALPHA');

// 1. fermé par défaut : appInfo n'annonce pas le solo, les deux appels refusent
Tenants::useSans();
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['solo'] === false, 'solo fermé par défaut');
verif(!appel(null, 'soloLien', ['libre@x.fr'])['ok'] && count(Mail::$sent) === 0, 'fermé : aucun lien envoyé');
verif(!appel(null, 'soloVerifier', [str_repeat('a', 48)])['ok'], 'fermé : aucune vérification');

// 2. ouvert
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['solo'] === true, 'solo ouvert : annoncé à l\'écran de connexion');
$n0 = count(Mail::$sent);
$r = appel(null, 'soloLien', ['Libre@X.fr ']); verif($r['ok'] && $r['data'] === ['envoye' => true], 'adresse libre : réponse « envoyé »');
verif(count(Mail::$sent) === $n0 + 1 && (Mail::$sent[$n0]['to'] ?? '') === 'libre@x.fr', 'le lien part à l\'adresse (minuscules, espaces retirés)');
$tk = jeton(); verif(strlen($tk) === 48, 'le lien contient un jeton de 48 caractères');
// adresse d'entreprise : même réponse, aucun e-mail
$n1 = count(Mail::$sent); $r2 = appel(null, 'soloLien', ['admin@alpha.fr']);
verif($r2['ok'] && $r2['data'] === $r['data'] && count(Mail::$sent) === $n1, 'adresse d\'une entreprise : même réponse, aucun e-mail (pas de divulgation)');
verif(!appel(null, 'soloLien', ['pas-une-adresse'])['ok'], 'adresse invalide refusée');

// 3. vérification : usage unique
$v = appel(null, 'soloVerifier', [$tk]); verif($v['ok'] && $v['data']['email'] === 'libre@x.fr', 'le lien confirme l\'adresse');
verif(!appel(null, 'soloVerifier', [$tk])['ok'], 'le lien ne sert qu\'une fois');
verif(!appel(null, 'soloVerifier', ['zzz'])['ok'] && !appel(null, 'soloVerifier', [str_repeat('0', 48)])['ok'], 'jeton invalide ou inconnu refusé');

// 4. expiration
appel(null, 'soloLien', ['expire@x.fr']); $tk2 = jeton();
$pdo->prepare('UPDATE cache SET expire = ? WHERE k = ?')->execute([time() - 1, 'SLT_' . hash('sha256', $tk2)]);
verif(!appel(null, 'soloVerifier', [$tk2])['ok'], 'lien expiré refusé');

// 5. l'adresse est entre-temps ajoutée à une entreprise : le lien ne sert plus
appel(null, 'soloLien', ['tarde@x.fr']); $tk3 = jeton();
$ta = donnees(appel(null, 'login', ['admin@alpha.fr', 'motdepasse1', 'ALPHA']), 'login ALPHA')['token'];
donnees(appel($ta, 'agentCreate', [['nom' => 'TARDE', 'email' => 'tarde@x.fr', 'role' => 'agent', 'password' => 'essai12345']]), 'ajout chez ALPHA');
Tenants::useSans();
$r = appel(null, 'soloVerifier', [$tk3]); verif(!$r['ok'] && stripos($r['error'], 'entreprise') !== false, 'adresse devenue celle d\'une entreprise : lien refusé');
$r = appel(null, 'soloVerifier', [$tk3]); verif(!$r['ok'] && stripos($r['error'], 'invalide') !== false, 'même un lien refusé est consommé (il ne peut pas être réessayé)');
for ($i = 0; $i < 25; $i++) { $r = appel(null, 'soloVerifier', [str_repeat('b', 48)]); } verif(!$r['ok'] && stripos($r['error'], 'tentatives') !== false, 'les vérifications ratées comptent dans la limite (20 par heure et par adresse IP)');

// 6. limites : 3 liens par heure et par adresse
for ($i = 0; $i < 3; $i++) appel(null, 'soloLien', ['rep@x.fr']);
verif(!appel(null, 'soloLien', ['rep@x.fr'])['ok'], '4e demande pour la même adresse refusée');

// 7. un jeton n'ouvre aucune session
verif(!appel($tk, 'me')['ok'] && !appel(null, 'me')['ok'], 'le jeton de confirmation n\'est pas une session');

echo "Sijil Solo, étape 2 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
