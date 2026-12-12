<?php
// Vérification rapide des modules récents sur la base de TEST déjà remplie par parity.sh (tableau de bord, import d'agents, fiche RH, périmètre) :
//   SIJIL_CONFIG=... php tests/smoke-recents.php     (données fictives ; n'efface rien)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
$log = fn($e, $p) => Rpc::call(null, 'login', [$e, $p]);
$a = $log('admin@demo.local', 'admin1234'); verif($a['ok'], 'connexion administrateur'); $ta = $a['data']['token'];
$tbx = Rpc::call($ta, 'tableauBord', []); verif($tbx['ok'] && array_key_exists('date_debut', $tbx['data']['contrats'][0] ?? []) && array_key_exists('jours_avant_debut', $tbx['data']['contrats'][0] ?? []), 'tableau de bord : date de mise en service des contrats (conformité)');
foreach ([['admin', $ta], ['chef', $log('karim@demo.local', 'demo1234')['data']['token'] ?? ''], ['client', $log('client@demo.local', 'demo1234')['data']['token'] ?? '']] as [$role, $t]) {
    $r = Rpc::call($t, 'tableauBord', []);
    verif($r['ok'] && $r['data']['role'] === $role && count($r['data']['tendance']) === 14 && isset($r['data']['jour']['T']), "tableau de bord $role" . ($r['ok'] ? '' : ' : ' . $r['error']));
    if ($r['ok']) verif(($role === 'admin') === isset($r['data']['comptes']) && ($role !== 'client') === isset($r['data']['demandes']), "blocs du tableau de bord réservés ($role)");
}
verif(!Rpc::call($log('hamlaoui@demo.local', 'demo1234')['data']['token'] ?? '', 'tableauBord', [])['ok'], 'tableau de bord refusé à un agent');
$csv = "Nom et prénom;E-mail;Fonction;Téléphone;Date de naissance;N° sécurité sociale (CNAS)\nESSAI IMPORT;essai.import@test.local;;0550000001;04/03/1984;840000000001\nSANS MAIL;;;;;\n";
$an = Rpc::call($ta, 'agentsImportAnalyser', [['nom' => 'a.csv', 'base64' => base64_encode($csv)]]);
verif($an['ok'] && $an['data']['nouveaux'] === 1 && $an['data']['erreurs'] === 1 && $an['data']['lignes'][0]['fiche']['date_naissance'] === '1984-03-04', 'analyse de l\'import' . ($an['ok'] ? '' : ' : ' . $an['error']));
if ($an['ok']) {
    $ap = Rpc::call($ta, 'agentsImportAppliquer', [['lignes' => [$an['data']['lignes'][0]]]]);
    verif($ap['ok'] && count($ap['data']['crees']) === 1, 'import appliqué' . ($ap['ok'] ? ' ' . json_encode($ap['data']['erreurs'], JSON_UNESCAPED_UNICODE) : ' : ' . $ap['error']));
    if ($ap['ok'] && $ap['data']['crees']) {
        $id = $ap['data']['crees'][0]['id'];
        $f = Rpc::call($ta, 'ficheRhGet', [$id]); verif($f['ok'] && $f['data']['nss'] === '840000000001', 'fiche RH lue');
        $s = Rpc::call($ta, 'ficheRhSave', [$id, ['telephone' => '0660000000', 'date_naissance' => '1984-03-04']]); verif($s['ok'] && $s['data']['telephone'] === '0660000000', 'fiche RH enregistrée');
        $tc = $log('karim@demo.local', 'demo1234')['data']['token'] ?? ''; verif(!Rpc::call($tc, 'ficheRhGet', [$id])['ok'], 'fiche RH refusée au responsable');
        $u = Rpc::call($ta, 'agentsUpdateMany', [[$id], ['role' => 'chef']]); verif($u['ok'], 'rôle en lot');
        $m = Rpc::call($ta, 'agentUpdate', [$id, ['portee' => 'tous', 'acces_rh' => true]]); verif($m['ok'] && $m['data']['portee'] === 'tous' && $m['data']['acces_rh'] === '1', 'périmètre et droit documents RH' . ($m['ok'] ? '' : ' : ' . $m['error']));
        Rpc::call($ta, 'agentUpdate', [$id, ['actif' => '0']]);
    }
}
// Sauvegarde complète en fichier et export des agents
$tcx = $log('karim@demo.local', 'demo1234')['data']['token'] ?? '';
verif(!Rpc::call($tcx, 'backupExport', [[]])['ok'] && !Rpc::call($tcx, 'agentsExport', [])['ok'], 'export refusé au responsable');
$ex = Rpc::call($ta, 'agentsExport', []); verif($ex['ok'] && preg_match('/^Agents_.*\.xlsx$/', $ex['data']['nom']) === 1 && substr(base64_decode($ex['data']['base64']), 0, 2) === 'PK', 'export des agents' . ($ex['ok'] ? '' : ' : ' . $ex['error']));
$bk = Rpc::call($ta, 'backupExport', [['documents' => true]]); verif($bk['ok'], 'sauvegarde exportée' . ($bk['ok'] ? '' : ' : ' . $bk['error']));
if ($bk['ok']) {
    $nbAgents = count(Agents::list()); $nbDoc = count(Store::readTable('Documents'));
    $jf = json_decode(base64_decode($bk['data']['base64']), true); verif(($jf['format'] ?? '') === 'sijil-sauvegarde' && !isset($jf['tables']['Clients']), 'format de la sauvegarde');
    Rpc::call($ta, 'agentCreate', [['nom' => 'AJOUTE APRES SAUVEGARDE', 'email' => 'apres.sauv@test.local', 'role' => 'agent', 'password' => 'apres12345']]);
    verif(!Rpc::call($ta, 'backupImport', [['base64' => $bk['data']['base64'], 'confirm' => 'oui']])['ok'], 'confirmation exigée');
    verif(!Rpc::call($ta, 'backupImport', [['base64' => base64_encode('nimporte quoi'), 'confirm' => 'RESTAURER']])['ok'], 'fichier invalide refusé');
    verif(!Rpc::call($tcx, 'backupImport', [['base64' => $bk['data']['base64'], 'confirm' => 'RESTAURER']])['ok'], 'restauration refusée au responsable');
    $ri = Rpc::call($ta, 'backupImport', [['base64' => $bk['data']['base64'], 'confirm' => 'RESTAURER']]);
    verif($ri['ok'] && count(Agents::list()) === $nbAgents && count(Store::readTable('Documents')) === $nbDoc, 'restauration depuis le fichier' . ($ri['ok'] ? '' : ' : ' . $ri['error']));
    verif(Rpc::call($ta, 'tableauBord', [])['ok'], 'application utilisable après restauration');
}
// Documents RH : données, aperçu, PDF rangé dans l'espace de l'agent, droits
$ag = null; foreach (Agents::list() as $x) if ($x['role'] === 'agent' && $x['actif'] === '1' && ($x['type'] ?? '') !== 'vehicule') { $ag = $x; break; }
if ($ag) {
    Rpc::call($ta, 'ficheRhSave', [$ag['id'], ['date_naissance' => '1984-03-04', 'lieu_naissance' => 'Alger', 'nss' => '840000000001']]);
    $up = Rpc::call($ta, 'agentUpdate', [$ag['id'], ['contrat_debut' => '2026-01-05', 'contrat_fin' => '2027-03-31']]); verif($up['ok'] && $up['data']['contrat_fin'] === '2027-03-31', 'dates de contrat de l\'agent' . ($up['ok'] ? '' : ' : ' . $up['error']));
    verif(!Rpc::call($ta, 'agentUpdate', [$ag['id'], ['contrat_debut' => '2027-05-01', 'contrat_fin' => '2027-03-31']])['ok'], 'fin de contrat avant le début refusée');
    $dc = Rpc::call($ta, 'modeleDonnees', [['type' => 'titre_conge', 'agent_id' => $ag['id']]]); verif($dc['ok'] && $dc['data']['champs']['expiration'] === '2027-03-31', 'expiration reprise de la fiche agent');
    // attestation de travail : « depuis » = date de recrutement, « jusqu'au » = aujourd'hui, par défaut ; le certificat garde une fin à saisir
    Rpc::call($ta, 'agentUpdate', [$ag['id'], ['date_entree' => '2024-02-12']]);
    $at = Rpc::call($ta, 'modeleDonnees', [['type' => 'attestation_travail', 'agent_id' => $ag['id']]]);
    verif($at['ok'] && $at['data']['champs']['date_debut'] === '2024-02-12' && $at['data']['champs']['date_fin'] === Dates::today(), 'attestation de travail : début = date de recrutement, fin = aujourd\'hui par défaut');
    $ce = Rpc::call($ta, 'modeleDonnees', [['type' => 'certificat_travail', 'agent_id' => $ag['id']]]); verif($ce['ok'] && $ce['data']['champs']['date_debut'] === '2024-02-12' && $ce['data']['champs']['date_fin'] !== '', 'certificat de travail : début = recrutement, fin préremplie (fin de contrat passée, sinon aujourd\'hui)');
    // depuis une demande : le bouton « Établir le document » est proposé et le document arrive prérempli
    $ch = null; foreach (Agents::list() as $x) if ($x['role'] === 'chef' && $x['actif'] === '1' && $x['origine'] === '') { $ch = $x; break; }
    foreach ([['attestation_travail', []], ['titre_conge', ['date_debut' => '2026-12-20', 'date_fin' => '2027-01-02']]] as [$ty, $extra]) {
        $dm = Rpc::call($ta, 'demandeCreate', [array_merge(['type' => $ty, 'agent_id' => $ag['id'], 'message' => 'essai'], $extra)]);
        if (!$dm['ok']) { verif(false, "demande $ty créée : " . $dm['error']); continue; }
        Rpc::call($ta, 'demandeRepondre', [$dm['data']['id'], 'acceptee', '']);
        $ls = Rpc::call($ta, 'demandesList', [])['data']; $dd = null; foreach (array_merge($ls['toHandle'], $ls['mine']) as $x) if ($x['id'] === $dm['data']['id']) $dd = $x;
        verif($dd && ($dd['modele'] ?? '') === $ty, "demande $ty : le bouton « Établir le document » est proposé");
        $pr = Rpc::call($ta, 'modeleDonnees', [['type' => $ty, 'agent_id' => $ag['id'], 'demande_id' => $dm['data']['id']]]);
        if ($ty === 'attestation_travail') verif($pr['ok'] && $pr['data']['champs']['date_debut'] === '2024-02-12' && $pr['data']['champs']['date_fin'] === Dates::today() && $pr['data']['champs']['fonction'] !== '', 'attestation depuis la demande : recrutement → aujourd\'hui, fonction reprise');
        else verif($pr['ok'] && $pr['data']['champs']['date_debut'] === '2026-12-20' && $pr['data']['champs']['date_fin'] === '2027-01-02' && $pr['data']['champs']['reprise'] === '2027-01-03' && $pr['data']['champs']['jours'] === '14', 'titre de congé depuis la demande : départ, fin, reprise et jours repris');
    }
    $ap0 = Rpc::call($ta, 'modeleApercu', [['type' => 'attestation_travail', 'agent_id' => $ag['id'], 'champs' => $at['data']['champs'] + ['ville' => 'Alger']]]); verif($ap0['ok'] && strpos($ap0['data']['html'], 'Au : ') !== false && strpos($ap0['data']['html'], date('d-m-Y')) !== false, 'attestation : « Au » = aujourd\'hui dans le document');
    $ch2 = $at['data']['champs']; $ch2['date_fin'] = ''; $ap1 = Rpc::call($ta, 'modeleApercu', [['type' => 'attestation_travail', 'agent_id' => $ag['id'], 'champs' => $ch2 + ['ville' => 'Alger']]]); verif($ap1['ok'] && strpos($ap1['data']['html'], 'à ce jour') !== false, 'attestation sans date de fin : « à ce jour »');
    foreach (['certificat_travail', 'attestation_travail', 'titre_conge'] as $ty) {
        $md = Rpc::call($ta, 'modeleDonnees', [['type' => $ty, 'agent_id' => $ag['id']]]); verif($md['ok'] && $md['data']['type'] === $ty, "documents RH : données $ty" . ($md['ok'] ? '' : ' : ' . $md['error']));
        if (!$md['ok']) continue;
        $ch = $md['data']['champs']; $ch['date_debut'] = ($ch['date_debut'] ?? '') ?: '2025-01-10'; $ch['date_fin'] = ($ch['date_fin'] ?? '') ?: '2026-09-30'; $ch['ville'] = ($ch['ville'] ?? '') ?: 'Alger';
        $ap = Rpc::call($ta, 'modeleApercu', [['type' => $ty, 'agent_id' => $ag['id'], 'champs' => $ch]]); verif($ap['ok'] && strpos($ap['data']['html'], '<h1>') !== false, "documents RH : aperçu $ty" . ($ap['ok'] ? '' : ' : ' . $ap['error']));
        $ge = Rpc::call($ta, 'modeleGenerer', [['type' => $ty, 'agent_id' => $ag['id'], 'champs' => $ch]]); verif($ge['ok'], "documents RH : PDF $ty" . ($ge['ok'] ? '' : ' : ' . $ge['error']));
        if ($ge['ok']) { $d = Rpc::call($ta, 'documentDownload', [$ge['data']['document']['id']]); verif($d['ok'] && substr(base64_decode($d['data']['base64']), 0, 5) === '%PDF-', "documents RH : $ty est un PDF rangé"); if ($d['ok']) file_put_contents(sys_get_temp_dir() . "/modele_$ty.pdf", base64_decode($d['data']['base64'])); }
    }
    verif(!Rpc::call($tcx, 'modeleDonnees', [['type' => 'titre_conge', 'agent_id' => $ag['id']]])['ok'], 'documents RH : refusé au responsable sans droit');
    verif(!Rpc::call($ta, 'modeleGenerer', [['type' => 'titre_conge', 'agent_id' => $ag['id'], 'champs' => ['nom' => 'X']]])['ok'], 'documents RH : champs incomplets refusés');
}
echo "modules récents : $ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
