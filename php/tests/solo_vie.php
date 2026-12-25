<?php
// Sijil Solo, étape 5 : comptes dormants, sauvegarde « SOLO », chiffres pour la console.
// SIJIL_CONFIG=/chemin/config-test.php php tests/solo_vie.php   (la base de TEST est vidée !)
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
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
$dir = sys_get_temp_dir() . '/sijil_solo_vie_' . getmypid(); $GLOBALS['SIJIL_CONFIG']['data_dir'] = $dir; @mkdir($dir, 0750, true);
$auj = Dates::today();
Setup::install('editeur@t.fr', 'editeurpw1', 'Editeur'); Params::set(['prestataire_nom' => 'MON ESPACE']);
$il = fn(int $j) => gmdate('Y-m-d H:i:s', time() - $j * 86400);
$id = fn(string $e) => (string)$pdo->query("SELECT id FROM solos WHERE email = '$e'")->fetchColumn();
$compte = fn(string $e) => (int)$pdo->query("SELECT COUNT(*) FROM solos WHERE email = '$e'")->fetchColumn();

// comptes : récent, dormant 340 j, dormant 400 j déjà averti il y a 40 j, averti il y a 10 j
foreach (['recent', 'dormant', 'condamne', 'averti'] as $n) { $t = nouveauSolo($n . '@solo.fr'); appel($t, 'soloRotationSave', [['rotation' => '4/4', 'statut' => 'T', 'depuis' => $auj]]); donnees(appel($t, 'soloCongeSave', [['du' => $auj, 'au' => $auj]]), 'congé ' . $n); donnees(appel($t, 'soloEvenementSave', [['jour' => $auj, 'libelle' => 'Test']]), 'événement ' . $n); $tk[$n] = $t; }
$pdo->exec("UPDATE solos SET derniere_connexion = '" . $il(340) . "' WHERE email = 'dormant@solo.fr'");
$pdo->exec("UPDATE solos SET derniere_connexion = '" . $il(400) . "', avert_le = '" . $il(40) . "' WHERE email = 'condamne@solo.fr'");
$pdo->exec("UPDATE solos SET derniere_connexion = '" . $il(380) . "', avert_le = '" . $il(10) . "' WHERE email = 'averti@solo.fr'");
$n0 = count(Mail::$sent);
$r = SoloEspace::maintenance();
verif($r['avertis'] === 1 && $r['supprimes'] === 1, 'un compte averti, un compte supprimé (' . json_encode($r) . ')');
verif($compte('recent@solo.fr') === 1 && $compte('dormant@solo.fr') === 1 && $compte('averti@solo.fr') === 1 && $compte('condamne@solo.fr') === 0, 'le récent, le dormant averti et l\'averti de 10 jours restent ; le condamné disparaît');
verif((int)$pdo->query("SELECT COUNT(*) FROM solo_evenements WHERE solo_id NOT IN (SELECT id FROM solos)")->fetchColumn() === 0 && (int)$pdo->query("SELECT COUNT(*) FROM solo_conges WHERE solo_id NOT IN (SELECT id FROM solos)")->fetchColumn() === 0, 'ses congés et événements disparaissent avec lui');
$m = end(Mail::$sent); verif(count(Mail::$sent) === $n0 + 1 && $m['to'] === 'dormant@solo.fr' && strpos($m['body'], '30') !== false, 'l\'avertissement part au dormant (30 jours pour se reconnecter)');
verif(strpos($m['body'], 'سيُحذف') !== false || strpos($m['subject'], 'سيُحذف') !== false, 'avertissement aussi en arabe et en anglais');
$r = SoloEspace::maintenance(); verif($r['avertis'] === 0 && $r['supprimes'] === 0 && count(Mail::$sent) === $n0 + 1, 'un seul avertissement par compte (pas de doublon le lendemain)');
// l'avertissement est suivi de 30 jours : le compte averti survit 29 jours puis disparaît s'il ne s'est pas reconnecté
$r = SoloEspace::maintenance(time() + 29 * 86400); verif($compte('dormant@solo.fr') === 1, 'le jour 29 le compte averti existe encore');
$r = SoloEspace::maintenance(time() + 31 * 86400); verif($compte('dormant@solo.fr') === 0, 'passé 30 jours sans reconnexion, le compte averti est supprimé');
verif($compte('dormant@solo.fr') === 0, 'compte dormant supprimé après les 30 jours');
verif($compte('averti@solo.fr') === 0, 'l\'averti de 10 jours est supprimé 20 jours plus tard');

// se reconnecter annule l'avertissement
$t = nouveauSolo('revient@solo.fr'); $pdo->exec("UPDATE solos SET derniere_connexion = '" . $il(340) . "' WHERE email = 'revient@solo.fr'");
SoloEspace::maintenance(); verif($pdo->query("SELECT avert_le FROM solos WHERE email = 'revient@solo.fr'")->fetchColumn() !== null, 'avertissement enregistré');
nouveauSolo('revient@solo.fr'); verif($pdo->query("SELECT avert_le FROM solos WHERE email = 'revient@solo.fr'")->fetchColumn() === null, 'une nouvelle connexion annule l\'avertissement');
$pdo->exec("UPDATE solos SET avert_le = '" . $il(5) . "', derniere_connexion = '" . $il(6) . "' WHERE email = 'revient@solo.fr'");
verif(appel($t, 'soloMoi')['ok'] && $pdo->query("SELECT avert_le FROM solos WHERE email = 'revient@solo.fr'")->fetchColumn() === null, 'une session ouverte qui sert annule aussi l\'avertissement');

// jamais plus de 50 e-mails par passage
for ($i = 0; $i < 60; $i++) $pdo->prepare("INSERT INTO solos (id, email, cree_le, derniere_connexion, verifie_le) VALUES (?,?,?,?,?)")->execute([bin2hex(random_bytes(8)), "masse$i@solo.fr", $il(400), $il(340), $il(1)]);
$r = SoloEspace::maintenance(); verif($r['avertis'] === 50, 'au plus 50 avertissements par passage (' . $r['avertis'] . ')');
$r = SoloEspace::maintenance(); verif($r['avertis'] === 10, 'les 10 restants le passage suivant');

// pas d'avertissement = pas de suppression : si l'envoi échoue
$GLOBALS['SIJIL_CONFIG']['mail_capture'] = false; $GLOBALS['SIJIL_CONFIG']['smtp'] = ['host' => '127.0.0.1', 'port' => 9, 'secure' => '', 'user' => '', 'pass' => ''];
$pdo->prepare("INSERT INTO solos (id, email, cree_le, derniere_connexion, verifie_le) VALUES (?,?,?,?,?)")->execute([bin2hex(random_bytes(8)), 'echec@solo.fr', $il(400), $il(340), $il(1)]);
$r = SoloEspace::maintenance(); verif($r['avertis'] === 0 && $compte('echec@solo.fr') === 1 && $pdo->query("SELECT avert_le FROM solos WHERE email = 'echec@solo.fr'")->fetchColumn() === null, 'envoi impossible : aucun avertissement enregistré, donc aucune suppression');
$GLOBALS['SIJIL_CONFIG']['mail_capture'] = true; unset($GLOBALS['SIJIL_CONFIG']['smtp']);
$pdo->exec("DELETE FROM solos WHERE email LIKE 'masse%' OR email = 'echec@solo.fr'");

// sauvegarde SOLO
verif(isset(Sauvegardes::espaces()['SOLO']) && Sauvegardes::espaces()['SOLO']['portee'] === 'solo', 'l\'espace SOLO existe quand le solo est ouvert');
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = false; verif(!isset(Sauvegardes::espaces()['SOLO']), 'fermé : pas d\'espace SOLO'); $GLOBALS['SIJIL_CONFIG']['solo_actif'] = true;
$b = Sauvegardes::creer('SOLO', 'auto', 'test'); verif($b['espace'] === 'SOLO' && $b['portee'] === 'solo', 'sauvegarde SOLO créée');
$rf = new ReflectionMethod('Sauvegardes', 'dechiffrer'); $rf->setAccessible(true);
$contenu = json_decode(json_decode($rf->invoke(null, (string)file_get_contents(Sauvegardes::racine() . '/SOLO/' . $b['id'] . '.sbk')), true)['contenu'], true);
verif(array_keys($contenu) === ['solo'] && array_keys($contenu['solo']) === ['solos', 'solo_evenements', 'solo_conges', 'solo_jours', 'solo_segments', 'solo_modifs'], 'le fichier contient les six tables solo et rien d\'autre (aucune donnée d\'entreprise)');
verif(count($contenu['solo']['solos']) === (int)$pdo->query('SELECT COUNT(*) FROM solos')->fetchColumn(), 'tous les comptes sont dans la sauvegarde');
verif(strpos(file_get_contents(Sauvegardes::racine() . '/SOLO/' . $b['id'] . '.sbk'), 'recent@solo.fr') === false, 'le fichier est chiffré (aucune adresse lisible)');
// rotation : 7 jours seulement, pas de conservation mensuelle
foreach ([1, 2, 3, 4, 5, 6, 7, 8, 40, 80, 120, 160, 200] as $i) { $d = gmdate('Y-m-d\TH:i:s\Z', time() - $i * 86400); $idm = 'S' . gmdate('YmdHis', time() - $i * 86400) . 'aaaaaaaa'; file_put_contents(Sauvegardes::racine() . "/SOLO/$idm.sbk", 'x'); file_put_contents(Sauvegardes::racine() . "/SOLO/$idm.json", json_encode(['id' => $idm, 'espace' => 'SOLO', 'type' => 'auto', 'portee' => 'solo', 'date' => $d, 'taille' => 1, 'sha256' => 'x', 'sha256_fichier' => 'x', 'version_app' => 'x', 'statut' => 'ok', 'par' => ''])); }
Sauvegardes::rotation('SOLO'); $gardees = array_filter(Sauvegardes::lister('SOLO'), fn($m) => $m['type'] === 'auto');
verif(count($gardees) === 7 && max(array_map(fn($m) => strtotime($m['date']), $gardees)) > time() - 2 * 86400 && min(array_map(fn($m) => strtotime($m['date']), $gardees)) > time() - 8 * 86400, 'rotation SOLO : 7 jours seulement, aucune conservation mensuelle (' . count($gardees) . ')');
// restauration
$avant = $compte('recent@solo.fr'); $pdo->exec("DELETE FROM solos WHERE email = 'recent@solo.fr'");
$r = appel(null, 'login', ['editeur@t.fr', 'editeurpw1', '']); $te = $r['data']['token'];
try { Sauvegardes::restaurer($b['id'], 'SOLO', 'pas le bon nom', 'test'); verif(false, 'confirmation exigée'); } catch (SijilError $e) { verif($e->errCode === 'CONFIRMATION', 'restauration SOLO : confirmation exigée'); }
$rr = Sauvegardes::restaurer($b['id'], 'SOLO', 'SOLO', 'test'); verif($rr['avant'] !== '' && $compte('recent@solo.fr') === $avant, 'restauration : le compte supprimé revient, une sauvegarde « avant restauration » est prise');
verif((int)$pdo->query("SELECT COUNT(*) FROM solo_evenements WHERE solo_id = '" . $id('recent@solo.fr') . "'")->fetchColumn() === 1, 'ses événements reviennent avec lui');
Setup::install('x@y.fr', 'xxxxxxxx1', 'X');
// une sauvegarde d'un autre espace ne se restaure pas sur SOLO
$e = Sauvegardes::creer('ADMIN', 'manuelle', 'test');
try { Sauvegardes::restaurer($e['id'], 'SOLO', 'SOLO', 'test'); verif(false, 'fichier d\'un autre espace refusé'); } catch (SijilError $x) { verif($x->errCode === 'ESPACE', 'la sauvegarde d\'un autre espace est refusée sur SOLO'); }

// chiffres pour la console : aucun compte, aucune adresse
$cl = JawlaAdmin::clients(time()); verif(isset($cl['solo']['comptes']) && $cl['solo']['comptes'] > 0 && strpos(json_encode($cl), '@solo.fr') === false, 'la console reçoit des chiffres, jamais une adresse');
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = false; verif(!isset(JawlaAdmin::clients(time())['solo']), 'solo fermé : rien dans la réponse de la console');
// la tâche planifiée
$GLOBALS['SIJIL_CONFIG']['solo_actif'] = true; Props::delete('SOLO_QUOTIDIEN'); $pdo->exec("DELETE FROM solos WHERE email LIKE 'masse%'");
foreach (glob(Sauvegardes::racine() . '/SOLO/*') as $f) @unlink($f);
Auto::run(); verif(count(Sauvegardes::lister('SOLO')) === 1, 'la tâche planifiée prend la sauvegarde SOLO si aucune n\'est récente');
Auto::run(); verif(count(Sauvegardes::lister('SOLO')) === 1, 'une seule fois par jour');
echo "Sijil Solo, étape 5 : $ok vérifications réussies, $ko échec(s)\n";
exit($ko ? 1 : 0);
