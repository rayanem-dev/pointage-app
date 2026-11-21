<?php
/**
 * Sauvegarde complète en fichier (miroir de Sauvegarde.gs) : un fichier .json « sijil-sauvegarde » téléchargeable et restaurable depuis un fichier,
 * lisible par les deux versions (Apps Script et PHP / MySQL). Administrateur seulement (vérifié dans le dispatcher).
 */
final class Sauvegarde {
    const FORMAT = 'sijil-sauvegarde'; const SCHEMA = 1; const MAX_DOCS = 20971520; const MAX_FICHIER = 41943040;
    const EXCLUES = ['Clients', 'Prospects', 'Depots'];
    const LOGOS = ['logo_prestataire_id', 'logo_client_id'];
    private static function tables(): array { return array_values(array_filter(array_keys(CFG()['TABLES']), fn($t) => !in_array($t, self::EXCLUES, true))); }
    private static function normaliser(string $name, $rows): array {
        $cols = CFG()['TABLES'][$name]; $out = [];
        foreach (is_array($rows) ? $rows : [] as $r) { if (!is_array($r)) continue; $o = []; foreach ($cols as $c) $o[$c] = isset($r[$c]) && !is_array($r[$c]) ? (string)$r[$c] : ''; $out[] = $o; }
        return $out;
    }
    public static function exporter(array $user, ?array $o): array {
        $o = $o ?: []; $avecDocs = ($o['documents'] ?? false) === true || ($o['documents'] ?? '') === '1';
        $tables = []; foreach (self::tables() as $t) $tables[$t] = Store::readTable($t);
        $pointage = Store::pdo()->query('SELECT agent_id, DATE_FORMAT(jour,"%Y-%m-%d") AS jour, statut FROM ' . Store::t('pointage') . ' ORDER BY jour, agent_id')->fetchAll();
        $soc = (string)(Params::get()['prestataire_nom'] ?? '');
        $out = ['format' => self::FORMAT, 'schema' => self::SCHEMA, 'source' => 'php', 'version' => CFG()['VERSION'], 'cree_le' => nowIso(), 'societe' => $soc, 'code' => Tenants::code(), 'tables' => $tables, 'pointage' => $pointage, 'fichiers' => []];
        $omis = 0; $total = 0;
        if ($avecDocs) {
            $ids = [];
            foreach ($tables['Documents'] as $d) if ($d['file_id'] !== '') $ids[$d['file_id']] = 1;
            foreach ($tables['Params'] as $p) if (in_array($p['cle'], self::LOGOS, true) && $p['valeur'] !== '') $ids[$p['valeur']] = 1;
            foreach (array_keys($ids) as $id) {
                $bytes = Files::bytes((string)$id); $meta = Files::meta((string)$id);
                if ($bytes === null || !$meta) { $omis++; continue; }
                if ($total + strlen($bytes) > self::MAX_DOCS) { $omis++; continue; }
                $total += strlen($bytes); $out['fichiers'][] = ['id' => $id, 'nom' => $meta['nom'], 'mime' => $meta['mime'], 'base64' => base64_encode($bytes)];
            }
        }
        $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $nom = 'Sauvegarde_Sijil_' . substr(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $soc ?: 'societe'), '_'), 0, 30) . '_' . gmdate('Y-m-d') . ($avecDocs ? '_avec_documents' : '') . '.json';
        return ['nom' => $nom, 'mime' => 'application/json', 'base64' => base64_encode($json), 'resume' => ['agents' => count($tables['Agents']), 'pointage' => count($pointage), 'documents' => count($tables['Documents']), 'fichiers' => count($out['fichiers']), 'fichiers_omis' => $omis, 'octets' => strlen($json)]];
    }
    private static function lire(array $o): array {
        if ((string)($o['confirm'] ?? '') !== 'RESTAURER') throw httpErr('Confirmation incorrecte : tapez RESTAURER');
        if (empty($o['base64'])) throw httpErr('Fichier manquant');
        $bytes = base64_decode((string)$o['base64'], true); if ($bytes === false || $bytes === '') throw httpErr('Fichier vide'); Demo::checkUpload(strlen($bytes));
        if (strlen($bytes) > self::MAX_FICHIER) throw httpErr('Fichier trop volumineux (40 Mo maximum)');
        $j = json_decode($bytes, true);
        if (!is_array($j)) throw httpErr("Ce fichier n'est pas une sauvegarde de Sijil (JSON illisible)");
        if (($j['format'] ?? '') !== self::FORMAT || !is_array($j['tables'] ?? null)) throw httpErr("Ce fichier n'est pas une sauvegarde de Sijil");
        if ((int)($j['schema'] ?? 0) > self::SCHEMA) throw httpErr("Sauvegarde faite par une version plus récente de Sijil : mettez l'application à jour avant de la restaurer");
        $ok = false; foreach (self::normaliser('Agents', $j['tables']['Agents'] ?? []) as $a) if ($a['role'] === 'admin' && $a['actif'] === '1' && $a['password_hash'] !== '') $ok = true;
        if (!$ok) throw httpErr("Sauvegarde refusée : elle ne contient aucun administrateur actif (vous ne pourriez plus vous connecter)");
        return $j;
    }
    public static function importer(array $user, ?array $o): array {
        $j = self::lire($o ?: []);
        $securite = Setup::backup($user, 'avant restauration');
        $carte = []; $recrees = 0;
        $params = self::normaliser('Params', $j['tables']['Params'] ?? []);
        foreach ($j['fichiers'] ?? [] as $f) {
            if (!is_array($f)) continue;
            $bytes = base64_decode((string)($f['base64'] ?? ''), true); if ($bytes === false) continue;
            try { $carte[(string)$f['id']] = Files::put((string)($f['nom'] ?? 'document'), (string)($f['mime'] ?? 'application/octet-stream'), $bytes); $recrees++; } catch (Throwable $e) { error_log('Fichier non restauré : ' . $e->getMessage()); }
        }
        $sansFichier = 0; $docs = [];
        foreach (self::normaliser('Documents', $j['tables']['Documents'] ?? []) as $d) {
            if (isset($carte[$d['file_id']])) { $d['file_id'] = $carte[$d['file_id']]; $docs[] = $d; }
            elseif ($d['file_id'] !== '' && Files::meta($d['file_id']) && Files::bytes($d['file_id']) !== null) $docs[] = $d;
            else $sansFichier++;
        }
        $n = 0;
        Store::withLock(function () use ($j, $docs, $carte, &$n) {
            foreach (self::tables() as $t) {
                if (!array_key_exists($t, $j['tables'])) continue;
                $rows = $t === 'Documents' ? $docs : self::normaliser($t, $j['tables'][$t]);
                if ($t === 'Params') foreach ($rows as $i => $p) if (in_array($p['cle'], self::LOGOS, true) && isset($carte[$p['valeur']])) $rows[$i]['valeur'] = $carte[$p['valeur']];
                Store::writeTable($t, $rows); $n++;
            }
        });
        $ids = []; foreach (Agents::list() as $a) $ids[$a['id']] = 1;
        $lignes = 0;
        Store::withLock(function () use ($j, $ids, &$lignes) {
            Store::pdo()->exec('DELETE FROM ' . Store::t('pointage'));
            $st = Store::pdo()->prepare('INSERT INTO ' . Store::t('pointage') . ' (agent_id, jour, statut) VALUES (?,?,?) ON DUPLICATE KEY UPDATE statut=VALUES(statut)');
            foreach ($j['pointage'] ?? [] as $r) {
                if (!is_array($r) || !Dates::isDate((string)($r['jour'] ?? '')) || !in_array($r['statut'] ?? '', CFG()['STATUTS'], true) || !isset($ids[$r['agent_id'] ?? ''])) continue;
                $st->execute([$r['agent_id'], $r['jour'], $r['statut']]); $lignes++;
            }
        });
        Store::reset();
        return ['tables' => $n, 'pointage' => $lignes, 'fichiers' => $recrees, 'documents_sans_fichier' => $sansFichier, 'securite' => $securite['nom'], 'source' => $j['source'] ?? '', 'version' => $j['version'] ?? '', 'cree_le' => $j['cree_le'] ?? ''];
    }
}
