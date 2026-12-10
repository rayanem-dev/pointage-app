<?php
/**
 * Fiche d'un agent : tout sur une personne (identité de poste, pointage du mois, dossier administratif, demandes, documents, fiche RH).
 * Chaque section vérifie ses propres droits : le client ne reçoit ni demandes, ni documents Sijil, ni fiche RH ; le responsable reçoit le dossier
 * seulement avec « acces_rh » ; la fiche RH est réservée à l'administrateur.
 */
final class AgentFiche {
    public static function get(array $u, $id, $month = null): array {
        $agent = null; foreach (Agents::visibleTo($u) as $a) if ($a['id'] === $id) $agent = $a;
        if (!$agent && $u['role'] !== 'client' && $id === $u['id']) $agent = Agents::get($id);
        if (!$agent) throw httpErr('Agent introuvable ou hors de votre périmètre', 'FORBIDDEN');
        $role = $u['role']; $staff = $role === 'admin' || $role === 'chef'; $vh = $agent['type'] === 'vehicule';
        $key = Dates::isMonthKey($month) ? $month : substr(Dates::today(), 0, 7);
        $g = Pointage::grid($key, [$agent], true); $row = $g['rows'][0];
        $chef = $agent['chef_id'] !== '' ? Agents::get($agent['chef_id']) : null;
        $out = ['role' => $role, 'agent' => ['id' => $agent['id'], 'nom' => $agent['nom'], 'type' => $vh ? 'vehicule' : 'personne', 'fonction' => $agent['fonction'], 'affectation' => $agent['affectation'], 'contrat' => $agent['contrat'], 'rotation' => $agent['rotation'], 'date_entree' => $agent['date_entree'] ?? '', 'contrat_debut' => $agent['contrat_debut'] ?? '', 'contrat_fin' => $agent['contrat_fin'] ?? '', 'actif' => $agent['actif'], 'chef' => $chef['nom'] ?? ''],
            'pointage' => ['month' => $key, 'label' => $g['label'], 'nd' => $g['nd'], 'days' => $row['days'], 'mois' => $row['mois'], 'cumul' => $row['cumul'], 'today' => $g['today'], 'feries' => $g['feries'], 'rotation' => $row['rotation']]];
        if ($staff) $out['agent']['email'] = $agent['email'];
        if (!$vh) {
            try { $d = DossierAdmin::lister($u, $id); $out['dossier'] = ['autorise' => true, 'etat' => $d['etat']]; } catch (Throwable $e) { $out['dossier'] = ['autorise' => false]; }
        }
        if ($staff && !$vh) {
            $dem = array_values(array_filter(Demandes::lister($u)['toHandle'], fn($d) => $d['agent_id'] === $id));
            $out['demandes'] = array_map(fn($d) => ['id' => $d['id'], 'type_label' => $d['type_label'], 'objet' => $d['objet'], 'statut' => $d['statut'], 'date_creation' => $d['date_creation']], array_slice($dem, 0, 10));
            try { $docs = Documents::list($u, $id); $out['documents'] = ['nb' => count($docs), 'derniers' => array_map(fn($x) => ['nom' => $x['nom_original'] ?: $x['titre'], 'type' => $x['type'], 'date' => $x['date']], array_slice($docs, 0, 5))]; } catch (Throwable $e) { /* hors périmètre */ }
        }
        if ($role === 'admin' && !$vh) $out['fiche_rh'] = AgentsImport::ficheGet($u, $id);
        return $out;
    }
}
