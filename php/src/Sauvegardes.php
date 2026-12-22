<?php
/**
 * Sauvegardes d'un espace (règle commune JawlaDev, docs/SAUVEGARDES-MULTISITES.md du dépôt de la console) :
 *  - un espace = l'éditeur (code « ADMIN », portée « editeur ») ou une entreprise (portée « espace ») ;
 *  - chaque sauvegarde est un fichier chiffré au repos (AES-256-GCM, clé propre à l'application hors dépôt) rangé hors du site, avec un manifeste
 *    (application, espace, portée, version de l'application, version du schéma, date, SHA-256 du contenu) ;
 *  - types : « auto » (déclenchée chaque nuit par la console), « manuelle », « avant_restauration » ;
 *  - rotation : 7 quotidiennes + la dernière de chaque mois (12 mois) pour les « auto » ; « avant_restauration » 30 jours ; 10 manuelles ;
 *  - restauration : refus si application, espace ou portée ne correspondent pas, ou si le schéma est plus récent ; confirmation par le nom de l'espace ;
 *    sauvegarde « avant_restauration » juste avant ; un seul espace à la fois ; journal.
 * Contenu : toutes les tables de l'espace et le pointage. L'annuaire des clients et les demandes d'essai (communs à tous les espaces) n'en font jamais partie.
 * Les fichiers (documents, logos) restent sur le serveur : ils ne sont pas copiés dans la sauvegarde.
 */
final class Sauvegardes {
    const APPLICATION = 'sijil'; const MAGIE = 'SBK1';
    const QUOTIDIENNES = 7; const MOIS = 12; const AVANT_JOURS = 30; const MANUELLES = 10;
    const EXCLUES = ['Clients', 'Prospects', 'Depots'];
    const TYPES = ['auto', 'manuelle', 'avant_restauration'];

    // ----- espaces -----
    public static function espaces(): array {
        $out = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur']];
        foreach (Store::withPrefixe('', fn() => Store::readTable('Clients')) as $c) {
            if (($c['classeur_id'] ?? '') === '' || ($c['code'] ?? '') === '') continue;
            $out[$c['code']] = ['code' => $c['code'], 'nom' => (string)$c['nom'], 'prefixe' => $c['classeur_id'], 'portee' => 'espace'];
        }
        if (SoloAcces::actif()) $out['SOLO'] = ['code' => 'SOLO', 'nom' => 'Sijil Solo', 'prefixe' => '', 'portee' => 'solo']; // comptes personnels (tables communes) : sauvegarde à part, conservée 7 jours
        return $out;
    }
    public static function espaceActuel(): string { return Sauvegarde::espace(); }
    private static function espace(string $code): array { $e = self::espaces()[strtoupper($code)] ?? null; if (!$e) throw httpErr('Espace introuvable'); return $e; }

    // ----- stockage et chiffrement -----
    public static function racine(): string {
        $d = rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/') . '/sauvegardes';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw httpErr('Dossier de sauvegarde inaccessible');
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        return $d;
    }
    private static function dir(string $espace): string {
        $d = self::racine() . '/' . preg_replace('/[^A-Z0-9_-]/', '', strtoupper($espace));
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) throw httpErr('Dossier de sauvegarde inaccessible');
        return $d;
    }
    /** Clé de chiffrement : config.php (backup_key), variable d'environnement SIJIL_BACKUP_KEY, sinon fichier généré dans le dossier de données (hors dépôt, hors web). */
    private static function cle(): string {
        $k = (string)conf('backup_key', '') ?: (string)getenv('SIJIL_BACKUP_KEY');
        if (strlen($k) < 32) {
            $f = self::racine() . '/.cle';
            if (!is_file($f)) { file_put_contents($f, bin2hex(random_bytes(32))); @chmod($f, 0600); }
            $k = trim((string)file_get_contents($f));
        }
        return hash('sha256', $k, true);
    }
    private static function chiffrer(string $clair): string {
        $iv = random_bytes(12); $tag = ''; $ct = openssl_encrypt($clair, 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) throw httpErr('Chiffrement de la sauvegarde impossible');
        return self::MAGIE . $iv . $tag . $ct;
    }
    private static function dechiffrer(string $blob): string {
        if (strlen($blob) < 33 || substr($blob, 0, 4) !== self::MAGIE) throw httpErr('Fichier de sauvegarde illisible');
        $r = openssl_decrypt(substr($blob, 32), 'aes-256-gcm', self::cle(), OPENSSL_RAW_DATA, substr($blob, 4, 12), substr($blob, 16, 16));
        if ($r === false) throw httpErr('Sauvegarde illisible : fichier altéré ou clé différente');
        return $r;
    }
    private static function tables(): array { return array_values(array_filter(array_keys(CFG()['TABLES']), fn($t) => !in_array($t, self::EXCLUES, true))); }

    // ----- création -----
    /** Sauvegarde d'un espace ; renvoie ses métadonnées (aucune donnée métier). */
    public static function creer(string $codeEspace, string $type = 'manuelle', string $par = ''): array {
        if (!in_array($type, self::TYPES, true)) throw httpErr('Type de sauvegarde invalide');
        $e = self::espace($codeEspace);
        try {
            $contenu = $e['portee'] === 'solo' ? ['solo' => SoloEspace::exporterTout()] : Store::withPrefixe($e['prefixe'], function () {
                $t = []; foreach (self::tables() as $n) $t[$n] = Store::readTable($n);
                $p = Store::pdo()->query('SELECT agent_id, DATE_FORMAT(jour,"%Y-%m-%d") AS jour, statut FROM ' . Store::t('pointage') . ' ORDER BY jour, agent_id')->fetchAll();
                return ['tables' => $t, 'pointage' => $p];
            });
            $json = json_encode($contenu, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            $date = gmdate('Y-m-d\TH:i:s\Z');
            $manifeste = ['application' => self::APPLICATION, 'espace' => $e['code'], 'portee' => $e['portee'], 'version_app' => CFG()['VERSION'], 'version_schema' => Sauvegarde::SCHEMA, 'date' => $date, 'sha256' => hash('sha256', $json)];
            $blob = self::chiffrer(json_encode(['manifest' => $manifeste, 'contenu' => $json], JSON_UNESCAPED_UNICODE));
            $id = 'S' . gmdate('YmdHis') . bin2hex(random_bytes(4)); $d = self::dir($e['code']);
            if (file_put_contents($d . '/' . $id . '.sbk', $blob) === false) throw httpErr('Écriture de la sauvegarde impossible');
            $meta = ['id' => $id, 'espace' => $e['code'], 'type' => $type, 'portee' => $e['portee'], 'date' => $date, 'taille' => strlen($blob), 'sha256' => $manifeste['sha256'], 'sha256_fichier' => hash('sha256', $blob), 'version_app' => CFG()['VERSION'], 'statut' => 'ok', 'par' => $par];
            file_put_contents($d . '/' . $id . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE));
            self::journaliser('creation', $e['code'], $id, $type, $par);
            if ($type === 'auto') self::rotation($e['code']);
            elseif ($type === 'avant_restauration' || $type === 'manuelle') self::rotation($e['code']);
            return self::publique($meta, '');
        } catch (Throwable $ex) { self::journaliser('echec', $e['code'], '', $type, $par, $ex->getMessage()); throw $ex; }
    }

    // ----- liste et rotation -----
    private static function metas(string $espace): array {
        $out = []; foreach (glob(self::dir($espace) . '/S*.json') ?: [] as $f) { $m = json_decode((string)file_get_contents($f), true); if (is_array($m) && !empty($m['id']) && is_file(substr($f, 0, -5) . '.sbk')) $out[] = $m; }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }
    /** Ce que la règle garde : 7 jours (la dernière « auto » de chaque jour), puis la dernière de chaque mois pendant 12 mois. */
    private static function gardes(array $metas, ?int $now = null, bool $mensuel = true): array {
        $now = $now ?? time(); $g = []; $jours = []; $mois = [];
        foreach ($metas as $m) { // du plus récent au plus ancien
            if ($m['type'] !== 'auto') continue;
            $j = substr($m['date'], 0, 10);
            if (!isset($jours[$j])) { $jours[$j] = $m['id']; if (count($jours) <= self::QUOTIDIENNES) { $g[$m['id']] = 'quotidienne'; continue; } }
            if (!$mensuel) continue; // Sijil Solo : 7 jours seulement (les données d'un compte supprimé disparaissent vite des sauvegardes)
            $mo = substr($m['date'], 0, 7);
            if (!isset($mois[$mo]) && !isset($g[$m['id']]) && $mo >= gmdate('Y-m', gmmktime(0, 0, 0, (int)gmdate('n', $now) - (self::MOIS - 1), 1, (int)gmdate('Y', $now)))) { $mois[$mo] = $m['id']; $g[$m['id']] = 'mensuelle'; } // 12 mois civils au plus (le mois en cours compte)
        }
        return $g;
    }
    public static function rotation(string $espace, ?int $now = null): int {
        $now = $now ?? time(); $metas = self::metas($espace); $g = self::gardes($metas, $now, strtoupper($espace) !== 'SOLO'); $sup = 0; $man = 0;
        foreach ($metas as $m) {
            $x = false;
            if ($m['type'] === 'auto') $x = !isset($g[$m['id']]);
            elseif ($m['type'] === 'avant_restauration') $x = $m['date'] < gmdate('Y-m-d\TH:i:s\Z', $now - self::AVANT_JOURS * 86400);
            elseif (++$man > self::MANUELLES) $x = true;
            if ($x) { @unlink(self::dir($espace) . '/' . $m['id'] . '.sbk'); @unlink(self::dir($espace) . '/' . $m['id'] . '.json'); $sup++; }
        }
        return $sup;
    }
    private static function publique(array $m, string $garde): array {
        return ['id' => $m['id'], 'espace' => $m['espace'], 'type' => $m['type'], 'portee' => $m['portee'], 'date' => $m['date'], 'taille' => (int)$m['taille'], 'sha256' => $m['sha256_fichier'] ?? $m['sha256'], 'version_app' => $m['version_app'], 'statut' => $m['statut'], 'garde' => $garde];
    }
    /** Sauvegardes d'un espace (ou de tous si null), avec ce que la rotation en garde. */
    public static function lister(?string $espace = null): array {
        $out = []; foreach (self::espaces() as $code => $e) {
            if ($espace !== null && strtoupper($espace) !== $code) continue;
            $metas = self::metas($code); $g = self::gardes($metas, null, $code !== 'SOLO');
            foreach ($metas as $m) $out[] = self::publique($m, $g[$m['id']] ?? '');
        }
        usort($out, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $out;
    }
    /** Dernière sauvegarde « auto » réussie la plus ancienne parmi les espaces (alerte de la console : un espace sans sauvegarde récente). */
    public static function derniereOk(): ?string {
        $min = null; foreach (self::espaces() as $code => $e) { $d = null; foreach (self::metas($code) as $m) if ($m['type'] === 'auto' && $m['statut'] === 'ok') { $d = $m['date']; break; } if ($d === null) return null; if ($min === null || $d < $min) $min = $d; }
        return $min;
    }
    /** Prochaine sauvegarde programmée par la console : minuit, heure d'Alger. */
    public static function prochaine(?int $now = null): string {
        $tz = new DateTimeZone('Africa/Algiers'); $d = (new DateTime('@' . ($now ?? time())))->setTimezone($tz); $d->setTime(0, 0, 0)->modify('+1 day');
        return $d->format('c');
    }

    // ----- téléchargement : lien signé à usage unique, quelques minutes -----
    public static function lienFichier(string $id, int $now = 0): array {
        $m = self::trouver($id); $now = $now ?: time(); $d = self::racine() . '/_liens'; if (!is_dir($d)) @mkdir($d, 0750, true);
        foreach (glob($d . '/*') ?: [] as $f) if ($now - (int)@filemtime($f) > 900) @unlink($f);
        $t = bin2hex(random_bytes(16)); file_put_contents($d . '/' . $t, json_encode(['id' => $m['id'], 'espace' => $m['espace'], 'exp' => $now + 300]));
        self::journaliser('lien', $m['espace'], $m['id'], $m['type'], '');
        return ['url' => rtrim(Mail::shell(), '/') . '/jawla-admin/v1/telechargement/' . $t, 'expire_le' => gmdate('Y-m-d\TH:i:s\Z', $now + 300), 'sha256' => $m['sha256_fichier'], 'taille' => (int)$m['taille']];
    }
    /** Consomme le jeton (une seule fois) et renvoie le fichier. */
    public static function fichierParJeton(string $token, int $now = 0): ?array {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null; $now = $now ?: time(); $f = self::racine() . '/_liens/' . $token;
        $h = @fopen($f, 'r+'); if (!$h) return null; flock($h, LOCK_EX); $l = json_decode((string)stream_get_contents($h), true); fclose($h); @unlink($f); // à usage unique
        if (!is_array($l) || $l['exp'] < $now) return null;
        $m = self::trouver($l['id']); $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk');
        if (hash('sha256', $blob) !== $m['sha256_fichier']) return null;
        self::journaliser('telechargement', $m['espace'], $m['id'], $m['type'], '');
        return ['nom' => 'sijil-' . strtolower($m['espace']) . '-' . gmdate('Ymd-His', strtotime($m['date'])) . '-' . $m['type'] . '.sbk', 'octets' => $blob, 'sha256' => $m['sha256_fichier']];
    }
    /** Téléchargement direct par l'administrateur de l'espace (écran de l'application). */
    public static function fichier(string $id, string $espaceAttendu): array {
        $m = self::trouver($id); if ($m['espace'] !== strtoupper($espaceAttendu)) throw httpErr('Accès refusé', 'FORBIDDEN');
        $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk'); if (hash('sha256', $blob) !== $m['sha256_fichier']) throw httpErr('Sauvegarde altérée');
        self::journaliser('telechargement', $m['espace'], $m['id'], $m['type'], '');
        return ['nom' => 'sijil-' . strtolower($m['espace']) . '-' . gmdate('Ymd-His', strtotime($m['date'])) . '-' . $m['type'] . '.sbk', 'mime' => 'application/octet-stream', 'base64' => base64_encode($blob)];
    }
    public static function trouver(string $id): array {
        if (!preg_match('/^S\d{14}[a-f0-9]{8}$/', $id)) throw httpErr('Sauvegarde introuvable', 'INTROUVABLE');
        foreach (array_keys(self::espaces()) as $code) foreach (self::metas($code) as $m) if ($m['id'] === $id) return $m;
        throw httpErr('Sauvegarde introuvable', 'INTROUVABLE');
    }
    public static function supprimer(string $id, string $espaceAttendu): void {
        $m = self::trouver($id); if ($m['espace'] !== strtoupper($espaceAttendu)) throw httpErr('Accès refusé', 'FORBIDDEN');
        @unlink(self::dir($m['espace']) . '/' . $m['id'] . '.sbk'); @unlink(self::dir($m['espace']) . '/' . $m['id'] . '.json');
        self::journaliser('suppression', $m['espace'], $m['id'], $m['type'], '');
    }

    // ----- restauration -----
    private static function norm(string $s): string { return preg_replace('/[^a-z0-9]/', '', mb_strtolower(Format::stripAccents($s))); }
    /** Le nom de l'espace cible retapé : son code, son nom dans l'annuaire, ou le nom de la société dans ses paramètres (éditeur : « éditeur » ou « admin »). */
    private static function confirmeOk(array $e, string $confirme): bool {
        $c = self::norm($confirme); if ($c === '') return false;
        $ok = [self::norm($e['code']), self::norm($e['nom'])];
        if ($e['code'] === 'ADMIN') $ok[] = 'editeur';
        if ($e['portee'] !== 'solo') { try { $ok[] = self::norm((string)(Store::withPrefixe($e['prefixe'], fn() => Params::get()['prestataire_nom'] ?? ''))); } catch (Throwable $x) { /* paramètres illisibles */ } }
        return in_array($c, array_filter($ok), true);
    }
    /** @return array{avant:string,tables:int,pointage:int} */
    public static function restaurer(string $id, string $espaceCible, string $confirme, string $par = ''): array {
        $m = self::trouver($id); $e = self::espace($espaceCible);
        if ($m['espace'] !== $e['code'] || $m['portee'] !== $e['portee']) throw httpErr("Cette sauvegarde n'appartient pas à l'espace « " . ($e['code'] === 'ADMIN' ? 'éditeur' : $e['nom']) . " » : restauration refusée", 'ESPACE');
        if (!self::confirmeOk($e, $confirme)) throw httpErr("Confirmation incorrecte : retapez le nom de l'espace (" . ($e['code'] === 'ADMIN' ? 'éditeur' : $e['nom']) . ')', 'CONFIRMATION');
        $blob = (string)file_get_contents(self::dir($m['espace']) . '/' . $m['id'] . '.sbk');
        if (hash('sha256', $blob) !== $m['sha256_fichier']) throw httpErr('Sauvegarde altérée : restauration refusée', 'ALTEREE');
        $p = json_decode(self::dechiffrer($blob), true); $mf = $p['manifest'] ?? null;
        if (!is_array($mf) || ($mf['application'] ?? '') !== self::APPLICATION || ($mf['espace'] ?? '') !== $e['code'] || ($mf['portee'] ?? '') !== $e['portee']) throw httpErr("Le contenu de la sauvegarde ne correspond pas à l'espace cible : restauration refusée", 'ESPACE');
        if ((int)($mf['version_schema'] ?? 0) > Sauvegarde::SCHEMA) throw httpErr("Sauvegarde faite par une version plus récente de Sijil : mettez l'application à jour avant de la restaurer", 'SCHEMA');
        $contenu = json_decode((string)($p['contenu'] ?? ''), true);
        if (!is_array($contenu) || hash('sha256', (string)$p['contenu']) !== ($mf['sha256'] ?? '')) throw httpErr('Contenu de la sauvegarde altéré : restauration refusée', 'ALTEREE');
        $avant = self::creer($e['code'], 'avant_restauration', $par);
        $n = 0; $lignes = 0;
        if ($e['portee'] === 'solo') {
            $n = SoloEspace::importerTout($contenu['solo'] ?? []);
            self::journaliser('restauration', $e['code'], $m['id'], $m['type'], $par, 'avant : ' . $avant['id']);
            return ['avant' => $avant['id'], 'tables' => $n, 'pointage' => 0];
        }
        Store::withPrefixe($e['prefixe'], function () use ($contenu, &$n, &$lignes) {
            Store::withLock(function () use ($contenu, &$n) {
                foreach (self::tables() as $t) { if (!isset($contenu['tables'][$t])) continue; Store::writeTable($t, Sauvegarde::normaliser($t, $contenu['tables'][$t])); $n++; }
            });
            $ids = []; foreach (Agents::list() as $a) $ids[$a['id']] = 1;
            Store::withLock(function () use ($contenu, $ids, &$lignes) {
                Store::pdo()->exec('DELETE FROM ' . Store::t('pointage'));
                $st = Store::pdo()->prepare('INSERT INTO ' . Store::t('pointage') . ' (agent_id, jour, statut) VALUES (?,?,?) ON DUPLICATE KEY UPDATE statut=VALUES(statut)');
                foreach ($contenu['pointage'] ?? [] as $r) { if (!is_array($r) || !Dates::isDate((string)($r['jour'] ?? '')) || !in_array($r['statut'] ?? '', CFG()['STATUTS'], true) || !isset($ids[$r['agent_id'] ?? ''])) continue; $st->execute([$r['agent_id'], $r['jour'], $r['statut']]); $lignes++; }
            });
            Store::reset();
        });
        self::journaliser('restauration', $e['code'], $m['id'], $m['type'], $par, 'avant : ' . $avant['id']);
        return ['avant' => $avant['id'], 'tables' => $n, 'pointage' => $lignes];
    }

    // ----- journal -----
    public static function journaliser(string $action, string $espace, string $id, string $type, string $par, string $detail = ''): void {
        try { file_put_contents(self::racine() . '/journal.log', json_encode(['le' => gmdate('Y-m-d\TH:i:s\Z'), 'action' => $action, 'espace' => $espace, 'id' => $id, 'type' => $type, 'par' => mb_substr($par, 0, 60), 'detail' => mb_substr($detail, 0, 160)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX); } catch (Throwable $e) { error_log('Journal des sauvegardes : ' . $e->getMessage()); }
    }
    public static function journal(?string $espace = null, int $max = 50): array {
        $f = self::racine() . '/journal.log'; if (!is_file($f)) return [];
        $out = []; foreach (array_reverse(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $l) { $j = json_decode($l, true); if (!is_array($j) || ($espace !== null && $j['espace'] !== strtoupper($espace))) continue; $out[] = $j; if (count($out) >= $max) break; }
        return $out;
    }
}
