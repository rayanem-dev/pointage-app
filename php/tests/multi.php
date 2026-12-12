<?php
// Plusieurs sociétés dans la même base : isolation, licences, console de l'éditeur, sessions, cron.
// SIJIL_CONFIG=/chemin/config-test.php php tests/multi.php   (la base de TEST est vidée !)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$pdo = Store::pdo(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec('DROP TABLE `' . $t . '`');
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
function appel($t, string $n, array $a = []) { return Rpc::call($t, $n, $a); }
function donnees($r, string $quoi) { if (!$r['ok']) { fwrite(STDERR, "ERREUR ($quoi) : " . $r['error'] . "\n"); return null; } return $r['data']; }
function refuse(array $r, string $re): bool { return !$r['ok'] && preg_match($re, $r['error']) === 1; }
$tables = fn(string $p) => array_values(array_filter($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), fn($t) => strpos($t, $p) === 0));

// 1. installation historique : une seule société, sans code
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['multi'] === false, 'une seule société tant que l\'annuaire est vide');
$e = donnees(appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']), 'login éditeur'); $te = $e['token'];
verif(donnees(appel($te, 'me'), 'me')['owner'] === true, 'l\'administrateur de l\'espace principal est l\'éditeur');

// 2. création de deux sociétés
$a = donnees(appel($te, 'clientCreate', [['code' => 'acme', 'nom' => 'ACME SARL', 'admin_email' => 'admin@acme.fr', 'admin_password' => 'acmepw123', 'fin_licence' => '']]), 'create ACME');
$b = donnees(appel($te, 'clientCreate', [['code' => 'BETA', 'nom' => 'BETA SPA', 'admin_email' => 'admin@beta.fr', 'admin_password' => 'betapw123', 'statut' => 'essai']]), 'create BETA');
verif($a && $a['client']['code'] === 'ACME' && strpos($a['message'], 'Code entreprise : ACME') !== false, 'société créée avec son code');
// détection de l'entreprise pendant la saisie du code
donnees(appel($te, 'clientCreate', [['code' => 'SETERSUD', 'nom' => 'SARL Setersud Services', 'admin_email' => 'admin@seter.fr', 'admin_password' => 'seterpw123']]), 'create SETERSUD');
donnees(appel($te, 'clientCreate', [['code' => 'ACMEX', 'nom' => 'ACMEX Industrie', 'admin_email' => 'admin@acmex.fr', 'admin_password' => 'acmexpw123']]), 'create ACMEX');
$det = fn($q) => donnees(appel(null, 'entrepriseDetecter', [$q]), 'détection ' . $q);
verif(($det('sarl Setersud')['code'] ?? '') === 'SETERSUD', 'détection : « sarl Setersud » donne SETERSUD');
verif(($det('Set')['code'] ?? '') === 'SETERSUD', 'détection : dès 3 lettres, entreprise unique');
verif(($det('Seters')['nom'] ?? '') === 'SARL Setersud Services', 'détection : renvoie le nom');
verif($det('Se') === null && $det('zzz') === null, 'détection : moins de 3 lettres ou inconnue = rien');
verif($det('acm') === null, 'détection : deux entreprises possibles = aucune (pas de liste divulguée)');
verif(($det('ACME')['code'] ?? '') === 'ACME', 'détection : code exact prioritaire');
verif($det('admin') === null && $det('demo') === null, 'détection : codes réservés jamais proposés');
foreach (['SETERSUD', 'ACMEX'] as $cc) appel($te, 'clientDelete', [$cc, $cc]); // retour à deux sociétés pour la suite
// sauvegardes serveur : jamais l'annuaire des clients ; une restauration ne le touche pas ; récupération si l'annuaire a été perdu
$bk = donnees(appel($te, 'backupCreate'), 'sauvegarde serveur');
$rf = new ReflectionMethod('Sauvegardes', 'dechiffrer'); $rf->setAccessible(true);
$cont = json_decode(json_decode($rf->invoke(null, (string)file_get_contents(Sauvegardes::racine() . '/ADMIN/' . $bk['id'] . '.sbk')), true)['contenu'], true);
verif(!isset($cont['tables']['Clients']) && !isset($cont['tables']['Prospects']) && isset($cont['tables']['Agents']), 'la sauvegarde ne contient pas l\'annuaire des clients');
$avant = count(Store::withPrefixe('', fn() => Store::readTable('Clients')));
// ancienne sauvegarde (ancien format, lisible) dont l'annuaire est vide : sa restauration ne vide pas l'annuaire
$dirB = rtrim((string)conf('data_dir'), '/') . '/backups'; @mkdir($dirB, 0750, true); $idVieux = 'B' . bin2hex(random_bytes(8));
file_put_contents("$dirB/$idVieux.json", json_encode(['nom' => 'Sauvegarde ancienne', 'date' => gmdate('Y-m-d\\TH:i:s'), 'dump' => ['tables' => ['Agents' => Store::readTable('Agents'), 'Params' => Store::readTable('Params'), 'Clients' => []], 'pointage' => []]]));
donnees(appel($te, 'backupRestore', [$idVieux, 'RESTAURER']), 'restauration ancien format');
Store::reset(); Tenants::recharger();
verif(count(Store::withPrefixe('', fn() => Store::readTable('Clients'))) === $avant, 'restaurer une sauvegarde ne touche pas à l\'annuaire des clients');
// annuaire perdu : retrouvé d'après la base, puis d'après une sauvegarde qui le contient
Store::withPrefixe('', fn() => Store::writeTable('Clients', [])); Tenants::recharger();
$rc = donnees(appel($te, 'annuaireRecuperation'), 'recuperation'); $codesO = array_column($rc['orphelines'] ?? [], 'code');
verif(in_array('ACME', $codesO, true) && $rc['dans_annuaire'] === 0, 'récupération : les entreprises de la base sont retrouvées');
$rr = donnees(appel($te, 'annuaireRecuperer', [['source' => 'base']]), 'récupérer'); Tenants::recharger();
$noms = array_column(donnees(appel($te, 'clients'), 'liste')['clients'] ?? [], 'code'); verif(in_array('ACME', $noms, true) && count($rr['ajoutes']) >= 1, 'récupération : ACME de retour dans l\'annuaire');
verif(count(donnees(appel($te, 'annuaireRecuperer', [['source' => 'base']]), 'récupérer 2')['ajoutes']) === 0, 'récupération : idempotente (rien en double)');
verif(refuse(appel($te, 'annuaireRecuperer', [['source' => 'x']]), '/Source inconnue/'), 'récupération : source inconnue refusée');
$ta2 = donnees(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), 'login ACME')['token'];
verif(!appel($ta2, 'annuaireRecuperation')['ok'], 'récupération réservée à l\'éditeur');
// « je ne reçois pas le code » : l'écran répond toujours pareil, mais l'éditeur voit pourquoi dans le journal
appel(null, 'passwordForgot', ['jean@nulle-part.fr', 'ZZZZ']); appel(null, 'passwordForgot', ['inconnu@acme.fr', 'ACME']); appel(null, 'passwordForgot', ['admin@acme.fr', 'ACME']);
$jm = donnees(appel($te, 'mailJournal'), 'journal e-mails'); $types = array_column($jm, 'type');
verif(in_array('societe_inconnue', $types, true) && in_array('adresse_inconnue', $types, true) && in_array('code_envoye', $types, true), 'journal des e-mails : société inconnue, adresse inconnue, code envoyé');
verif(strpos(json_encode($jm), 'admin@acme.fr') === false && strpos(json_encode($jm), 'ad***@acme.fr') !== false, 'journal des e-mails : adresses masquées');
verif(!appel($ta2, 'mailJournal')['ok'], 'journal des e-mails réservé à l\'éditeur');
// liens des e-mails : adresse définitive (sous-domaine) et code entreprise inclus
$sauv = $GLOBALS['SIJIL_CONFIG']['app_url'] ?? null;
foreach (['https://jawladev.com/sijil/', 'https://www.jawladev.com/sijil', ''] as $vieux) { $GLOBALS['SIJIL_CONFIG']['app_url'] = $vieux; verif(Mail::shell() === 'https://sijil.jawladev.com/', 'adresse des e-mails : « ' . $vieux . ' » devient https://sijil.jawladev.com/'); }
$GLOBALS['SIJIL_CONFIG']['app_url'] = 'https://autre-hebergeur.dz/sijil/'; verif(Mail::shell() === 'https://autre-hebergeur.dz/sijil/', 'adresse propre à un autre hébergement : respectée');
$GLOBALS['SIJIL_CONFIG']['app_url'] = 'https://jawladev.com/sijil/';
$cl = donnees(appel($ta2, 'agentCreate', [['nom' => 'CLIENT ESSAI', 'email' => 'client.essai@acme.fr', 'role' => 'client', 'password' => 'client12345']]), 'compte client ACME');
Mail::$sent = []; donnees(appel($ta2, 'agentEnvoyerAcces', [$cl['agent']['id']]), 'envoi des accès');
verif(count(Mail::$sent) === 1 && strpos(Mail::$sent[0]['body'], 'Lien : https://sijil.jawladev.com/?c=ACME') !== false && strpos(Mail::$sent[0]['body'], 'Code entreprise : ACME') !== false && Mail::$sent[0]['cta']['url'] === 'https://sijil.jawladev.com/?c=ACME', 'e-mail d\'accès : lien du sous-domaine avec ?c=CODE et code entreprise rappelé');
if ($sauv === null) unset($GLOBALS['SIJIL_CONFIG']['app_url']); else $GLOBALS['SIJIL_CONFIG']['app_url'] = $sauv;
// garde-fou de restauration : un fichier d'un autre espace est refusé (éditeur <-> entreprise)
$fAcme = donnees(appel($ta2, 'backupExport', [[]]), 'export ACME'); $fEd = donnees(appel($te, 'backupExport', [[]]), 'export éditeur');
$ins = donnees(appel($te, 'backupInspecter', [['base64' => $fAcme['base64']]]), 'inspecter'); verif($ins['identique'] === false && $ins['code'] === 'ACME' && $ins['actuel'] === 'ADMIN', 'fichier ACME inspecté depuis l\'espace éditeur : espace différent');
verif(refuse(appel($te, 'backupImport', [['nom' => 'a.json', 'base64' => $fAcme['base64'], 'confirm' => 'RESTAURER']]), '/vient de .* mais vous êtes dans/'), 'restaurer un fichier ACME dans l\'espace éditeur : refusé');
verif(refuse(appel($te, 'backupImport', [['nom' => 'a.json', 'base64' => $fAcme['base64'], 'confirm' => 'RESTAURER', 'forcer' => 'ACME']]), '/vient de/'), 'confirmation avec le mauvais code : refusé');
verif(refuse(appel($ta2, 'backupImport', [['nom' => 'e.json', 'base64' => $fEd['base64'], 'confirm' => 'RESTAURER']]), '/vient de .* mais vous êtes dans/'), 'restaurer un fichier de l\'éditeur dans ACME : refusé');
verif(donnees(appel($ta2, 'backupInspecter', [['base64' => $fAcme['base64']]]), 'inspecter 2')['identique'] === true, 'son propre fichier : même espace');
$ancien = json_decode(base64_decode($fAcme['base64']), true); unset($ancien['code']); $ancien['societe'] = 'Une autre société'; $leg = base64_encode(json_encode($ancien));
verif(donnees(appel($ta2, 'backupInspecter', [['base64' => $leg]]), 'inspecter ancien')['identique'] === false, 'fichier ancien sans code : comparé au nom de la société');
verif(donnees(appel($ta2, 'me'), 'me ACME')['espace'] === 'ACME' && donnees(appel($te, 'me'), 'me éd')['espace'] === 'ADMIN', 'me : espace ACME / ADMIN');
verif(!in_array($bk['id'], array_column(donnees(appel($ta2, 'backupList'), 'liste ACME'), 'id'), true), 'une société ne voit pas les sauvegardes des autres');
verif(count($tables('c_acme_')) >= 15 && count($tables('c_beta_')) >= 15, 'chaque société a son jeu de tables');
verif(refuse(appel($te, 'clientCreate', [['code' => 'ACME', 'nom' => 'X', 'admin_email' => 'x@x.fr']]), '/existe déjà/'), 'code en double refusé');
verif(refuse(appel($te, 'clientCreate', [['code' => 'ADMIN', 'nom' => 'X', 'admin_email' => 'x@x.fr']]), '/Code : 2 à 20/'), 'code réservé refusé');
$liste = donnees(appel($te, 'clients'), 'clients'); verif(count($liste['clients']) === 2, 'la liste ne montre que les sociétés clientes (pas l\'espace principal)');
verif(Tenants::multi(), 'l\'annuaire est actif');

// 3. connexion par code
verif(donnees(appel(null, 'appInfo', ['']), 'appInfo')['multi'] === true, 'plusieurs sociétés : l\'accueil demande un code');
verif(donnees(appel(null, 'appInfo', ['ACME']), 'appInfo ACME')['prestataire'] === 'ACME SARL', 'le code donne le nom de la société');
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', '']), '/Code entreprise requis/'), 'connexion sans code refusée');
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'BETA']), '/incorrect/'), 'un compte ACME ne se connecte pas chez BETA');
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'INCONNU']), '/Code entreprise inconnu/'), 'code inconnu refusé');
$ta = donnees(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'acme', true]), 'login ACME'); $tb = donnees(appel(null, 'login', ['admin@beta.fr', 'betapw123', 'BETA']), 'login BETA');
verif(donnees(appel($ta['token'], 'me'), 'me ACME')['code'] === 'ACME' && donnees(appel($ta['token'], 'me'), 'me')['owner'] === false, 'session ACME : code ACME, pas éditeur');
verif(refuse(appel($ta['token'], 'clients'), '/éditeur/'), 'la console est réservée à l\'éditeur');

// 4. isolation des données
$ag = donnees(appel($ta['token'], 'agentCreate', [['nom' => 'AGENT ACME', 'email' => 'ag@acme.fr', 'role' => 'agent', 'password' => 'agentpw123']]), 'agent ACME');
donnees(appel($tb['token'], 'agentCreate', [['nom' => 'AGENT BETA', 'email' => 'ag@beta.fr', 'role' => 'agent', 'password' => 'agentpw123']]), 'agent BETA');
donnees(appel($tb['token'], 'agentCreate', [['nom' => 'MEME MAIL', 'email' => 'commun@t.fr', 'role' => 'agent', 'password' => 'betapw456']]), 'agent BETA commun');
donnees(appel($ta['token'], 'agentCreate', [['nom' => 'MEME MAIL', 'email' => 'commun@t.fr', 'role' => 'agent', 'password' => 'acmepw456']]), 'même e-mail dans ACME (autorisé : sociétés séparées)');
$noms = fn($t) => array_map(fn($x) => $x['nom'], donnees(appel($t, 'agentsManage'), 'agentsManage') ?? []);
verif(in_array('AGENT ACME', $noms($ta['token']), true) && !in_array('AGENT BETA', $noms($ta['token']), true), 'ACME ne voit pas les agents de BETA');
verif(in_array('AGENT BETA', $noms($tb['token']), true) && !in_array('AGENT ACME', $noms($tb['token']), true), 'BETA ne voit pas les agents d\'ACME');
verif(!in_array('AGENT ACME', $noms($te), true) && !in_array('AGENT BETA', $noms($te), true), 'l\'espace principal ne voit aucune société cliente');
verif(donnees(appel(null, 'login', ['commun@t.fr', 'acmepw456', 'ACME']), 'même mail ACME') !== null && refuse(appel(null, 'login', ['commun@t.fr', 'acmepw456', 'BETA']), '/incorrect/'), 'même e-mail dans deux sociétés : chacun entre dans la sienne');
donnees(appel($ta['token'], 'pointer', [['agent_id' => $ag['agent']['id'], 'date' => Dates::today(), 'statut' => 'T']]), 'pointage ACME');
verif((int)$pdo->query('SELECT COUNT(*) FROM `c_acme_pointage`')->fetchColumn() === 1 && (int)$pdo->query('SELECT COUNT(*) FROM `c_beta_pointage`')->fetchColumn() === 0, 'le pointage n\'est que dans les tables d\'ACME');
verif(donnees(appel($ta['token'], 'documentUpload', [['agent_id' => $ag['agent']['id'], 'type' => 'ats', 'nom' => 'a.pdf', 'base64' => base64_encode('%PDF-1.4 essai')]]), 'document ACME') !== null && is_dir(rtrim((string)conf('data_dir'), '/') . '/files/c_acme'), 'les fichiers d\'ACME sont dans leur dossier');
Store::setPrefix(''); verif(count(Agents::list()) === 1, 'l\'espace principal ne contient que son administrateur');

// 5. « rester connecté » retrouve la bonne société
$r = donnees(appel(null, 'resume', [$ta['remember']]), 'resume'); verif($r && strpos($ta['remember'], 'ACME.') === 0 && donnees(appel($r['token'], 'me'), 'me')['code'] === 'ACME', 'le jeton « rester connecté » rouvre la société ACME');
verif(refuse(appel(null, 'resume', ['BETA.' . substr($ta['remember'], 5)]), '/Session expirée/'), 'jeton rattaché à une autre société refusé');

// 6. licences : consultation seule 30 jours, puis blocage ; suspension
$hier = Dates::addDays(Dates::today(), -3);
donnees(appel($te, 'clientUpdate', ['ACME', ['fin_licence' => $hier]]), 'licence expirée');
$tl = donnees(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), 'login en consultation seule');
verif(donnees(appel($tl['token'], 'agentsManage'), 'lecture') !== null, 'consultation seule : la lecture reste possible');
verif(refuse(appel($tl['token'], 'agentCreate', [['nom' => 'X', 'email' => 'x@acme.fr', 'role' => 'agent']]), '/consultation seule/'), 'consultation seule : aucune modification');
verif(donnees(appel($tl['token'], 'me'), 'me')['licence']['lecture_seule'] === true, 'la licence est signalée à l\'interface');
verif(donnees(appel($tb['token'], 'agentsManage'), 'BETA intacte') !== null, 'l\'autre société n\'est pas touchée');
donnees(appel($te, 'clientUpdate', ['ACME', ['fin_licence' => Dates::addDays(Dates::today(), -40)]]), 'licence bloquée');
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), '/Licence expirée/'), 'après 30 jours : connexion bloquée');
verif(refuse(appel($ta['token'], 'agentsManage'), '/Licence expirée/'), 'après 30 jours : sessions ouvertes bloquées');
donnees(appel($te, 'clientUpdate', ['ACME', ['fin_licence' => '', 'statut' => 'suspendu']]), 'suspension');
verif(refuse(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), '/suspendu/'), 'société suspendue : connexion refusée');
donnees(appel($te, 'clientUpdate', ['ACME', ['statut' => 'actif']]), 'réactivation');
verif(donnees(appel(null, 'login', ['admin@acme.fr', 'acmepw123', 'ACME']), 'login après réactivation') !== null, 'réactivée : connexion rétablie');

// 7. accès support de l'éditeur
$ac = donnees(appel($te, 'clientAcces', ['BETA']), 'clientAcces'); verif($ac && donnees(appel($ac['token'], 'me'), 'me support')['code'] === 'BETA', 'l\'éditeur ouvre l\'espace de BETA sans mot de passe');
verif(count(donnees(appel($te, 'clientUtilisateurs', ['BETA']), 'utilisateurs')) >= 3 && count(donnees(appel($te, 'clientAdmins', ['BETA']), 'admins')) === 1, 'utilisateurs et administrateurs d\'une société');
$mj = donnees(appel($te, 'clientAdminUpdate', ['BETA', ['id' => donnees(appel($te, 'clientAdmins', ['BETA']), 'a')[0]['id'], 'reinit' => true]]), 'reinit'); verif($mj && strlen($mj['password']) >= 8 && donnees(appel(null, 'login', ['admin@beta.fr', $mj['password'], 'BETA']), 'login nouveau mot de passe') !== null, 'mot de passe du gérant réinitialisé');
verif(count(donnees(appel($te, 'connexions'), 'connexions')['entreprises']) === 3, 'l\'éditeur voit l\'activité de toutes les sociétés');

// 8. tâche planifiée : chaque société, une par une
$vus = []; Tenants::pourChaque(function ($code) use (&$vus) { $vus[] = [$code, Store::prefix()]; return 1; });
verif(count($vus) === 3 && in_array(['ACME', 'c_acme_'], $vus, true) && in_array(['BETA', 'c_beta_'], $vus, true), 'le cron parcourt l\'espace principal et chaque société');
donnees(appel($te, 'clientUpdate', ['BETA', ['statut' => 'suspendu']]), 'suspendre BETA'); $vus = []; Tenants::pourChaque(function ($code) use (&$vus) { $vus[] = $code; return 1; });
verif(!in_array('BETA', $vus, true), 'le cron saute une société suspendue');
donnees(appel($te, 'clientUpdate', ['BETA', ['statut' => 'actif']]), 'réactiver BETA');

// 9. suppression
verif(refuse(appel($te, 'clientDelete', ['BETA', 'FAUX']), '/Confirmation incorrecte/'), 'suppression : code de confirmation exigé');
verif(donnees(appel($te, 'clientDelete', ['BETA', 'BETA']), 'suppression')['supprime'] === 'BETA' && $tables('c_beta_') === [] && count($tables('c_acme_')) >= 15, 'supprimer BETA efface ses tables et seulement les siennes');
echo "multi-sociétés : $ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
