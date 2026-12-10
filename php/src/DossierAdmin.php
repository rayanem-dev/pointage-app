<?php
/**
 * Dossier administratif de l'agent : ses pièces scannées (pièce d'identité, diplômes, RIB…), distinct des documents produits par Sijil.
 * Confidentiel. Lecture : l'agent (son dossier seulement), l'administrateur (prestataire), le responsable d'équipe ayant la case « acces_rh »
 * (agents qu'il voit), le client du contrat (lecture seule, agents de son contrat). Écriture : administrateur ou responsable avec « acces_rh ».
 * L'agent peut déposer ses propres pièces : elles sont « à vérifier » tant qu'un responsable autorisé ne les a pas validées ou refusées (motif).
 * Les fichiers sont rangés hors du site (Files) et ne sont jamais envoyés par e-mail ; chaque consultation par un tiers est journalisée.
 */
final class DossierAdmin {
    /** categorie => [libellé, obligatoire, a une date d'expiration] */
    const CATEGORIES = [
        'demande' => ["Demande d'emploi manuscrite", true, false],
        'cv' => ['Curriculum vitae détaillé et signé', true, false],
        'diplome' => ['Copie certifiée conforme du diplôme', true, false],
        'experience' => ['Attestations ou certificats de travail (expérience)', true, false],
        'identite' => ["Copie de la carte d'identité nationale", true, true],
        'naissance' => ["Extrait d'acte de naissance", true, false],
        'famille' => ["Fiche familiale d'état civil (agents mariés)", false, false],
        'residence' => ['Certificat de résidence', true, false],
        'casier' => ['Extrait du casier judiciaire (bulletin n° 3, moins de 3 mois)', true, true],
        'service' => ['Situation vis-à-vis du service national', true, false],
        'anem' => ["Attestation d'inscription à l'ANEM (carte de demandeur d'emploi)", true, false],
        'cnas' => ["Attestation d'affiliation CNAS (n° de sécurité sociale)", true, false],
        'bancaire' => ["Relevé d'identité bancaire ou postal (RIB / CCP)", true, false],
        'medical' => ["Certificat médical d'aptitude", true, true],
        'photo' => ["Photo d'identité", true, false],
        'permis' => ['Permis de conduire (conducteurs)', false, true],
        'autre' => ['Autre pièce', false, false],
    ];
    const ALERTE_JOURS = 30;
    const JOURNAL_MAX = 300;
    const MAX_PIECES = 60; // par agent
    const EXT_OK = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp'];

    public static function toutes(): array { return Store::readTable('DossierAdmin'); }
    private static function aAccesRh(array $u): bool { return $u['role'] === 'admin' || ($u['role'] === 'chef' && ($u['acces_rh'] ?? '') === '1'); }
    private static function voit(array $u, string $agentId): bool { foreach (Agents::visibleTo($u) as $a) if ($a['id'] === $agentId) return true; return false; }
    /** Lecture : l'agent lui-même, le prestataire, le responsable autorisé (ses agents), le client (agents de son contrat). */
    private static function peutLire(array $u, string $agentId): bool {
        if ($u['id'] === $agentId) return true;
        if ($u['role'] === 'agent') return false;
        if ($u['role'] === 'admin') return true;
        if ($u['role'] === 'chef' && ($u['acces_rh'] ?? '') !== '1') return false;
        return self::voit($u, $agentId);
    }
    private static function peutEcrire(array $u, string $agentId): bool {
        if (!self::aAccesRh($u)) return false;
        return $u['role'] === 'admin' || self::voit($u, $agentId);
    }
    private static function exigerLire(array $u, string $agentId): void { if (!self::peutLire($u, $agentId)) throw httpErr('Accès refusé', 'FORBIDDEN'); }
    private static function exigerEcrire(array $u, string $agentId): void {
        if (!self::aAccesRh($u)) throw httpErr('Accès refusé', 'FORBIDDEN');
        if (!self::peutEcrire($u, $agentId)) throw httpErr("Cet agent n'est pas dans votre groupe", 'FORBIDDEN');
    }
    private static function agentValide(string $agentId): array {
        $a = Agents::get($agentId);
        if (!$a || $a['type'] === 'vehicule') throw httpErr('Agent introuvable');
        return $a;
    }
    private static function statutOf(array $d): string { return in_array($d['statut'] ?? '', ['a_verifier', 'refuse'], true) ? $d['statut'] : 'valide'; }
    private static function pub(array $d): array {
        unset($d['file_id'], $d['depose_id']); $d['statut'] = self::statutOf($d);
        $j = self::joursAvant($d['expire_le']);
        $d['expire_dans'] = $j; $d['expiree'] = $j !== null && $j < 0; $d['bientot'] = $j !== null && $j >= 0 && $j <= self::ALERTE_JOURS;
        return $d;
    }
    private static function joursAvant(string $iso): ?int {
        if (!Dates::isDate($iso)) return null;
        return (int)floor((strtotime($iso . ' 00:00:00 UTC') - strtotime(Dates::today() . ' 00:00:00 UTC')) / 86400);
    }
    private static function categories(): array {
        $o = []; foreach (self::CATEGORIES as $k => $c) $o[] = ['id' => $k, 'libelle' => $c[0], 'obligatoire' => $c[1], 'expire' => $c[2]];
        return $o;
    }
    /** État du dossier : catégories obligatoires manquantes, pièces expirées ou proches de l'échéance. */
    private static function etat(array $pieces): array {
        $presentes = []; foreach ($pieces as $p) if ($p['statut'] === 'valide') $presentes[$p['categorie']] = true;
        $manque = []; foreach (self::CATEGORIES as $k => $c) if ($c[1] && empty($presentes[$k])) $manque[] = $k;
        $expirees = 0; $bientot = 0; $verif = 0;
        foreach ($pieces as $p) { if ($p['statut'] === 'a_verifier') $verif++; if ($p['statut'] !== 'valide') continue; if ($p['expiree']) $expirees++; elseif ($p['bientot']) $bientot++; }
        return ['manque' => $manque, 'nb' => count($pieces), 'expirees' => $expirees, 'bientot' => $bientot, 'a_verifier' => $verif, 'complet' => !$manque && !$expirees];
    }
    private static function journaliser(array $u, string $action, string $agentId, string $detail): void {
        try {
            $j = json_decode((string)(Props::get('DOSSIER_JOURNAL') ?? ''), true); if (!is_array($j)) $j = [];
            array_unshift($j, ['le' => nowIso(), 'par' => $u['nom'] ?? '', 'role' => $u['role'], 'action' => $action, 'agent_id' => $agentId, 'detail' => mb_substr($detail, 0, 120)]);
            Props::set('DOSSIER_JOURNAL', json_encode(array_slice($j, 0, self::JOURNAL_MAX), JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) { error_log('Journal du dossier : ' . $e->getMessage()); }
    }

    // ----- API -----
    public static function lister(array $u, $agentId = null): array {
        $agentId = (string)($agentId ?: $u['id']); self::exigerLire($u, $agentId); $a = self::agentValide($agentId);
        $p = array_values(array_filter(self::toutes(), fn($d) => $d['agent_id'] === $agentId));
        usort($p, fn($x, $y) => [$x['categorie'], $y['depose_le']] <=> [$y['categorie'], $x['depose_le']]);
        $p = array_map([self::class, 'pub'], $p);
        return ['agent' => ['id' => $a['id'], 'nom' => $a['nom']], 'pieces' => $p, 'categories' => self::categories(), 'etat' => self::etat($p), 'peut_ecrire' => self::peutEcrire($u, $agentId), 'peut_deposer' => $u['role'] === 'agent' && $u['id'] === $agentId, 'moi' => $u['id']];
    }
    /** Vue d'ensemble : pour chaque agent visible, nombre de pièces, catégories manquantes, pièces expirées. */
    public static function resume(array $u): array {
        if ($u['role'] === 'agent' || ($u['role'] === 'chef' && ($u['acces_rh'] ?? '') !== '1')) throw httpErr('Accès refusé', 'FORBIDDEN');
        $par = []; foreach (self::toutes() as $d) $par[$d['agent_id']][] = self::pub($d);
        $out = [];
        foreach (Agents::visibleTo($u) as $a) {
            if ($a['type'] === 'vehicule' || $a['role'] === 'client') continue;
            $e = self::etat($par[$a['id']] ?? []);
            $out[] = ['id' => $a['id'], 'nom' => $a['nom'], 'fonction' => $a['fonction'], 'nb' => $e['nb'], 'manque' => $e['manque'], 'expirees' => $e['expirees'], 'bientot' => $e['bientot'], 'a_verifier' => $e['a_verifier'], 'complet' => $e['complet']];
        }
        return ['agents' => $out, 'categories' => self::categories()];
    }
    public static function ajouter(array $u, ?array $data): array {
        $data = $data ?? []; $soiMeme = $u['role'] === 'agent';
        $agentId = $soiMeme ? (string)$u['id'] : (string)($data['agent_id'] ?? ''); // l'agent ne dépose que dans son propre dossier
        if (!$soiMeme) self::exigerEcrire($u, $agentId);
        $agent = self::agentValide($agentId);
        if (count(array_filter(self::toutes(), fn($x) => $x['agent_id'] === $agentId)) >= self::MAX_PIECES) throw httpErr('Dossier plein : ' . self::MAX_PIECES . ' pièces au maximum');
        $cat = (string)($data['categorie'] ?? ''); if (!isset(self::CATEGORIES[$cat])) throw httpErr('Catégorie de pièce invalide');
        $nom = (string)($data['nom'] ?? ''); $ext = preg_match('/\.([a-z0-9]{1,8})$/i', $nom, $m) ? strtolower($m[1]) : '';
        if (!isset(self::EXT_OK[$ext])) throw httpErr('Format non accepté : PDF ou image (JPG, PNG…) seulement');
        if (empty($data['base64'])) throw httpErr('Fichier manquant');
        $b = base64_decode((string)$data['base64'], true); if ($b === false || $b === '') throw httpErr('Fichier manquant');
        Demo::checkUpload(strlen($b));
        if (strlen($b) > CFG()['MAX_UPLOAD_BYTES']) throw httpErr('Fichier trop volumineux (10 Mo maximum)');
        $expire = trim((string)($data['expire_le'] ?? '')); if ($expire !== '' && !Dates::isDate($expire)) throw httpErr("Date d'expiration invalide");
        if (!self::CATEGORIES[$cat][2]) $expire = '';
        $mime = self::EXT_OK[$ext];
        if (!empty($data['pdf']) && in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp'], true)) {
            try { $pdf = Pdf::fromImage($b); if ($pdf !== null) { $b = $pdf; $mime = 'application/pdf'; $ext = 'pdf'; } } catch (Throwable $e) { /* l'image reste telle quelle */ }
        }
        $stem = trim(mb_substr(preg_replace('/[^A-Za-z0-9À-ÿ]+/u', '-', preg_replace('/\.[a-z0-9]+$/i', '', $nom)), 0, 40), '-');
        $fichier = Documents::whoOf($agent) . '_Dossier_' . $cat . ($stem !== '' ? '_' . $stem : '') . '.' . $ext;
        $fid = Files::put($fichier, $mime, $b);
        $d = ['id' => newId('D'), 'agent_id' => $agentId, 'categorie' => $cat, 'libelle' => mb_substr(trim((string)($data['libelle'] ?? '')), 0, 120), 'file_id' => $fid, 'nom_original' => $fichier, 'mime' => $mime, 'expire_le' => $expire, 'depose_par' => $u['nom'] ?? '', 'depose_le' => nowIso(), 'depose_id' => $u['id'], 'statut' => $soiMeme ? 'a_verifier' : 'valide', 'motif' => ''];
        Store::writeTable('DossierAdmin', array_merge(self::toutes(), [$d]));
        self::journaliser($u, $soiMeme ? 'depot' : 'ajout', $agentId, self::CATEGORIES[$cat][0]);
        return self::pub($d);
    }
    public static function modifier(array $u, $id, ?array $patch): array {
        $patch = $patch ?? []; $all = self::toutes(); $i = null; foreach ($all as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Pièce introuvable', 'FORBIDDEN');
        self::exigerEcrire($u, $all[$i]['agent_id']);
        if (array_key_exists('libelle', $patch)) $all[$i]['libelle'] = mb_substr(trim((string)$patch['libelle']), 0, 120);
        if (array_key_exists('expire_le', $patch)) {
            $e = trim((string)$patch['expire_le']); if ($e !== '' && !Dates::isDate($e)) throw httpErr("Date d'expiration invalide");
            $all[$i]['expire_le'] = self::CATEGORIES[$all[$i]['categorie']][2] ? $e : '';
        }
        Store::writeTable('DossierAdmin', $all); self::journaliser($u, 'modification', $all[$i]['agent_id'], self::CATEGORIES[$all[$i]['categorie']][0]);
        return self::pub($all[$i]);
    }
    /** Validation ou refus (avec motif) d'une pièce déposée par l'agent. */
    public static function decider(array $u, $id, $decision, $motif = ''): array {
        $all = self::toutes(); $i = null; foreach ($all as $k => $x) if ($x['id'] === $id) $i = $k;
        if ($i === null) throw httpErr('Pièce introuvable', 'FORBIDDEN');
        self::exigerEcrire($u, $all[$i]['agent_id']);
        if (!in_array($decision, ['valide', 'refuse'], true)) throw httpErr('Décision invalide');
        $motif = mb_substr(trim((string)$motif), 0, 200);
        if ($decision === 'refuse' && $motif === '') throw httpErr('Indiquez le motif du refus');
        $all[$i]['statut'] = $decision; $all[$i]['motif'] = $decision === 'refuse' ? $motif : '';
        Store::writeTable('DossierAdmin', $all);
        self::journaliser($u, $decision === 'valide' ? 'validation' : 'refus', $all[$i]['agent_id'], self::CATEGORIES[$all[$i]['categorie']][0]);
        return self::pub($all[$i]);
    }
    /** Pièces déposées par les agents en attente de validation (pour le tableau de bord de ceux qui peuvent les valider). */
    public static function aVerifier(array $u): int {
        if (!self::aAccesRh($u)) return 0;
        $ids = []; foreach (Agents::visibleTo($u) as $a) $ids[$a['id']] = true;
        return count(array_filter(self::toutes(), fn($d) => self::statutOf($d) === 'a_verifier' && ($u['role'] === 'admin' || isset($ids[$d['agent_id']]))));
    }
    public static function telecharger(array $u, $id): array {
        foreach (self::toutes() as $d) if ($d['id'] === $id) {
            self::exigerLire($u, $d['agent_id']);
            $b = Files::bytes($d['file_id']); if ($b === null) throw httpErr('Fichier introuvable sur le serveur');
            if ($u['id'] !== $d['agent_id']) self::journaliser($u, 'consultation', $d['agent_id'], $d['nom_original']);
            return ['nom' => $d['nom_original'], 'mime' => $d['mime'], 'base64' => base64_encode($b)];
        }
        throw httpErr('Pièce introuvable', 'FORBIDDEN');
    }
    public static function supprimer(array $u, $id): void {
        $all = self::toutes(); $d = null; foreach ($all as $x) if ($x['id'] === $id) $d = $x;
        if (!$d) throw httpErr('Pièce introuvable', 'FORBIDDEN');
        if ($u['role'] === 'agent') { // l'agent retire seulement ce qu'il a déposé lui-même et qui n'est pas encore validé
            if ($d['agent_id'] !== $u['id'] || ($d['depose_id'] ?? '') !== $u['id'] || self::statutOf($d) === 'valide') throw httpErr('Accès refusé', 'FORBIDDEN');
        } else self::exigerEcrire($u, $d['agent_id']);
        Files::delete($d['file_id']);
        Store::writeTable('DossierAdmin', array_values(array_filter($all, fn($x) => $x['id'] !== $id)));
        self::journaliser($u, 'suppression', $d['agent_id'], $d['nom_original']);
    }
    /** Journal des accès au dossier : administrateur seulement. */
    public static function journal(array $u): array {
        if ($u['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        $j = json_decode((string)(Props::get('DOSSIER_JOURNAL') ?? ''), true); $noms = []; foreach (Agents::list() as $a) $noms[$a['id']] = $a['nom'];
        return array_map(fn($x) => $x + ['agent' => $noms[$x['agent_id']] ?? ''], is_array($j) ? $j : []);
    }
}
