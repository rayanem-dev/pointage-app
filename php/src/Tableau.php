<?php
/** Tableau de bord d'accueil, adapté au rôle (administrateur, responsable d'équipe, client). Miroir de appscript/Tableau.gs. */
final class Tableau {
    private static function compter(array $rows, int $i): array {
        $c = ['T' => 0, 'R' => 0, 'ABS' => 0, 'vide' => 0, 'prevuT' => 0, 'prevuR' => 0];
        foreach ($rows as $r) { $d = $r['days'][$i] ?? []; $s = $d['statut'] ?? ''; if (in_array($s, ['T', 'R', 'ABS'], true)) $c[$s]++; elseif (empty($r['demande'])) { $c['vide']++; if (($d['prevu'] ?? '') === 'T') $c['prevuT']++; if (($d['prevu'] ?? '') === 'R') $c['prevuR']++; } }
        return $c;
    }
    /** Étapes de mise en route d'une nouvelle entreprise, cochées d'après les données déjà saisies (administrateur seulement). */
    private static function miseEnRoute(array $tous, array $agentsP, array $chefs): array {
        $p = Params::get(); $client = trim((string)($p['client_nom'] ?? ''));
        $steps = [
            ['id' => 'identite', 'cible' => 'setup:prestataire', 'fait' => trim((string)($p['prestataire_nom'] ?? '')) !== '' && $client !== '' && $client !== 'Client'],
            ['id' => 'contrat', 'cible' => 'setup:contrat', 'fait' => count(Contrats::contrats()) > 0 && count(Contrats::fonctions()) > 0],
            ['id' => 'personnel', 'cible' => 'setup:agents', 'fait' => count($agentsP) > 0],
            ['id' => 'affectation', 'cible' => 'setup:agents', 'fait' => count(array_filter($agentsP, fn($a) => $a['contrat'] !== '' && $a['fonction'] !== '')) > 0],
            ['id' => 'responsables', 'cible' => 'setup:utilisateurs', 'fait' => count($chefs) > 0],
            ['id' => 'pointage', 'cible' => '/pointer', 'fait' => count(Pointage::monthsWithData()) > 0],
            ['id' => 'attachement', 'cible' => '/exports', 'fait' => count(Store::readTable('AttachementsValides')) > 0],
        ];
        return ['etapes' => $steps, 'faites' => count(array_filter($steps, fn($x) => $x['fait'])), 'total' => count($steps)];
    }
    public static function get(array $u): array {
        if ($u['role'] === 'agent') throw httpErr('Accès refusé', 'FORBIDDEN');
        $today = Dates::today(); $key = substr($today, 0, 7); $di = (int)substr($today, 8, 2) - 1;
        $agents = Agents::visibleTo($u); $g = Pointage::grid($key, $agents, true);
        $pers = array_values(array_filter($g['rows'], fn($r) => $r['type'] !== 'vehicule')); $vh = array_values(array_filter($g['rows'], fn($r) => $r['type'] === 'vehicule'));
        $cp = self::compter($pers, $di); $cv = self::compter($vh, $di);
        $parF = [];
        foreach ($pers as $r) { $f = $r['fonction'] !== '' ? $r['fonction'] : '—'; if (!isset($parF[$f])) $parF[$f] = ['fonction' => $f, 'T' => 0, 'R' => 0, 'ABS' => 0, 'vide' => 0, 'total' => 0]; $s = $r['days'][$di]['statut'] ?? ''; $parF[$f][in_array($s, ['T', 'R', 'ABS'], true) ? $s : 'vide']++; $parF[$f]['total']++; }
        $prev = null; $tendance = [];
        for ($k = 13; $k >= 0; $k--) {
            $d = Dates::addDays($today, -$k); $idx = (int)substr($d, 8, 2) - 1;
            if (substr($d, 0, 7) === $key) $rows = $pers; else { if ($prev === null) $prev = array_values(array_filter(Pointage::grid(substr($d, 0, 7), $agents, false)['rows'], fn($r) => $r['type'] !== 'vehicule')); $rows = $prev; }
            $c = self::compter($rows, $idx); $tendance[] = ['date' => $d, 'T' => $c['T'], 'R' => $c['R'], 'ABS' => $c['ABS'], 'vide' => $c['vide']];
        }
        $numeros = []; foreach ($agents as $a) if ($a['contrat'] !== '') $numeros[$a['contrat']] = true;
        if ($u['role'] === 'client' && $u['contrat'] !== '') $numeros = [$u['contrat'] => true];
        $eff = Contrats::effectifs(); $contrats = [];
        foreach ($eff['contrats'] as $c) {
            if ($u['role'] !== 'admin' && !isset($numeros[$c['numero']])) continue;
            $inf = Contrats::info($c['numero']) ?? []; $fin = $inf['date_fin'] ?? '';
            $deb = $inf['date_debut'] ?? ''; $contrats[] = ['numero' => $c['numero'], 'client' => $c['client'], 'date_debut' => Dates::isDate($deb) ? $deb : '', 'jours_avant_debut' => Dates::isDate($deb) ? Dates::diffDays($today, $deb) : null, 'date_fin' => $fin, 'jours_restants' => $fin !== '' ? Dates::diffDays($today, $fin) : null,
                'fonctions' => array_map(fn($f) => ['libelle' => $f['libelle'], 'nature' => $f['nature'], 'besoin' => $f['besoin'], 'affectes' => $f['affectes']], $c['fonctions']),
                'besoin' => array_sum(array_map(fn($f) => (float)$f['besoin'], $c['fonctions'])), 'affectes' => array_sum(array_map(fn($f) => $f['affectes'], $c['fonctions']))];
        }
        $out = ['role' => $u['role'], 'today' => $today, 'label' => $g['label'], 'effectif' => ['personnes' => count($pers), 'vehicules' => count($vh)], 'jour' => $cp, 'vehicules' => ['T' => $cv['T'], 'autres' => count($vh) - $cv['T']], 'fonctions' => array_values($parF), 'tendance' => $tendance, 'contrats' => $contrats, 'rotation' => $eff['rotation']];
        // statistiques du mois en cours (jours pointés, personnel) et jours de matériel en service
        $mT = $mR = $mA = $mV = 0; foreach ($pers as $r) { $mT += (int)$r['mois']['T']; $mR += (int)$r['mois']['R']; $mA += (int)$r['mois']['ABS']; } foreach ($vh as $r) $mV += (int)$r['mois']['T'];
        $out['mois'] = ['label' => $g['label'], 'T' => $mT, 'R' => $mR, 'ABS' => $mA, 'taux' => $mT + $mR + $mA ? (int)round($mT / ($mT + $mR + $mA) * 100) : 0, 'vehT' => $mV];
        if ($u['role'] === 'admin' || ($u['role'] === 'chef' && ($u['acces_rh'] ?? '') === '1')) $out['dossiers'] = DossierAdmin::aVerifier($u);
        if ($u['role'] === 'admin' || $u['role'] === 'chef') {
            $L = Demandes::lister($u)['toHandle'];
            $out['demandes'] = ['en_cours' => count(array_filter($L, fn($d) => $d['statut'] === 'en_attente' || ($d['statut'] === 'acceptee' && $d['envoi_id'] === ''))), 'direction' => count(array_filter($L, fn($d) => $d['statut'] === 'envoyee')), 'a_cloturer' => count(array_filter($L, fn($d) => !empty($d['a_cloturer'])))];
            $out['depots'] = count(array_filter(Store::readTable('Depots'), fn($r) => $u['role'] === 'admin' || $r['depose_id'] === $u['id']));
            $out['remarques'] = Remarques::countNew($u);
        }
        if ($u['role'] === 'admin') {
            $tous = array_values(array_filter(Agents::list(), fn($a) => $a['actif'] === '1'));
            $agentsP = array_values(array_filter($tous, fn($a) => $a['role'] === 'agent' && $a['type'] !== 'vehicule'));
            $chefs = array_values(array_filter($tous, fn($a) => $a['role'] === 'chef' && $a['origine'] === ''));
            $fiches = []; foreach (Store::readTable('FichesRH') as $f) $fiches[$f['agent_id']] = $f;
            $suivis = array_filter($tous, fn($a) => Agents::isPerson($a) && $a['type'] !== 'vehicule');
            $sans = 0; foreach ($agentsP as $a) { $suivi = false; foreach ($chefs as $c) if (Agents::suit($c, $a)) $suivi = true; if (!$suivi) $sans++; }
            $out['comptes'] = ['agents' => count($agentsP), 'responsables' => count($chefs), 'vehicules' => count(array_filter($tous, fn($a) => $a['type'] === 'vehicule')), 'sans_responsable' => $sans,
                'fiches_incompletes' => count(array_filter($suivis, fn($a) => !isset($fiches[$a['id']]) || $fiches[$a['id']]['date_naissance'] === '' || $fiches[$a['id']]['nss'] === ''))];
            $mp = Dates::addMonths($key, -1); $valides = Store::readTable('AttachementsValides'); $av = [];
            foreach (Contrats::contrats() as $c) { $okv = false; foreach ($valides as $v) if ($v['contrat'] === $c['numero'] && $v['mois'] === $mp) $okv = true; if (!$okv) $av[] = $c['numero']; }
            $out['mise_en_route'] = self::miseEnRoute($tous, $agentsP, $chefs);
            $out['attachement'] = ['mois' => $mp, 'a_valider' => $av]; $out['licence'] = null; // une installation = une société : pas de licence à suivre
        }
        if ($u['role'] === 'client') {
            $der = null; foreach (Store::readTable('AttachementsValides') as $v) if (($u['contrat'] === '' || $v['contrat'] === $u['contrat']) && (!$der || $v['mois'] > $der['mois'])) $der = $v;
            $out['dernier_attachement'] = $der ? ['mois' => $der['mois'], 'numero' => $der['numero'], 'contrat' => $der['contrat']] : null;
        }
        return $out;
    }
}
