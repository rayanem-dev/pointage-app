<?php
// Vérification rapide des modules récents sur la base de TEST déjà remplie par parity.sh (tableau de bord, import d'agents, fiche RH, périmètre) :
//   SIJIL_CONFIG=... php tests/smoke-recents.php     (données fictives ; n'efface rien)
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
$ok = 0; $ko = 0;
function verif(bool $c, string $quoi) { global $ok, $ko; if ($c) $ok++; else { $ko++; fwrite(STDERR, "ECHEC : $quoi\n"); } }
$log = fn($e, $p) => Rpc::call(null, 'login', [$e, $p]);
$a = $log('admin@demo.local', 'admin1234'); verif($a['ok'], 'connexion administrateur'); $ta = $a['data']['token'];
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
$md = Rpc::call($ta, 'modeleDonnees', [['type' => 'titre_conge']]); verif(!$md['ok'] && strpos($md['error'], 'pas encore disponible') !== false, 'documents RH : message clair');
echo "modules récents : $ok vérifications réussies, $ko échec(s)\n"; exit($ko ? 1 : 0);
