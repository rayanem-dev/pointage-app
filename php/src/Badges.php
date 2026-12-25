<?php
/**
 * Badges du personnel (brique « Badges » de DashBoard-Infra : moteur `badges.js` + `qrcode.js` copiés tels quels dans public/).
 * Le serveur ne dessine rien : il fournit les personnes visibles, les réglages de l'entreprise (Props BADGES_CFG), la photo des personnes qui en ont une
 * (celle de « Mon profil »), et garde l'historique des numéros attribués (Props BADGES_HISTO) pour qu'un badge réimprimé garde son numéro.
 * Droit : l'administrateur ; le responsable d'équipe pour son équipe, sauf si la case « Badges » lui a été retirée (Agents::peutBadges).
 */
final class Badges {
    const CFG = 'BADGES_CFG', HISTO = 'BADGES_HISTO', MAX_HISTO = 3000;
    private static function exiger(array $u): void { if (!Agents::peutBadges($u)) throw httpErr('Accès refusé', 'FORBIDDEN'); }
    private static function texte($v, int $n): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', (string)($v ?? ''))), 0, $n); }
    private static function reglages(): array {
        $r = json_decode((string)(Props::get(self::CFG) ?? ''), true); $r = is_array($r) ? $r : [];
        $p = Params::get(); $nom = trim((string)($p['prestataire_nom'] ?? ''));
        return ['titre' => (string)($r['titre'] ?? 'BADGE'), 'base' => (string)($r['base'] ?? $nom), 'structure' => (string)($r['structure'] ?? ''), 'couleur' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($r['couleur'] ?? '')) ? $r['couleur'] : '#16598D',
            'qr' => !isset($r['qr']) || !empty($r['qr']), 'photo' => !isset($r['photo']) || !empty($r['photo']), 'formatNumero' => (string)($r['formatNumero'] ?? '{base}-BADGE N° {nn}/{annee}'),
            'decalage' => ['x' => (float)($r['decalage']['x'] ?? 0), 'y' => (float)($r['decalage']['y'] ?? 0)], 'decalageVerso' => ['x' => (float)($r['decalageVerso']['x'] ?? 0), 'y' => (float)($r['decalageVerso']['y'] ?? 0)]];
    }
    private static function logo(): string {
        $id = (string)(Params::get()['logo_prestataire_id'] ?? ''); if ($id === '') return '';
        $m = Files::meta($id); $b = Files::bytes($id);
        return ($m && $b !== null && strlen($b) <= 400000 && in_array($m['mime'], ['image/png', 'image/jpeg', 'image/gif'], true)) ? 'data:' . $m['mime'] . ';base64,' . base64_encode($b) : '';
    }
    private static function histo(): array { $h = json_decode((string)(Props::get(self::HISTO) ?? ''), true); return is_array($h) ? $h : []; }
    private static function visibles(array $u): array { return array_values(array_filter(Agents::visibleTo($u), fn($a) => $a['role'] !== 'client' && Agents::isPerson($a))); }

    /** Personnes (sans photo : elles se chargent à la demande), réglages, historique, entreprise et logo. */
    public static function donnees(array $u): array {
        self::exiger($u); $p = Params::get();
        $ag = array_map(fn($a) => ['id' => $a['id'], 'nom' => $a['nom'], 'fonction' => $a['fonction'], 'affectation' => $a['affectation'], 'contrat' => $a['contrat'], 'photo' => Props::get(Profil::cle($a['id'])) !== null && Props::get(Profil::cle($a['id'])) !== ''], self::visibles($u));
        return ['agents' => $ag, 'reglages' => self::reglages(), 'histo' => array_slice(self::histo(), -self::MAX_HISTO), 'entreprise' => trim((string)($p['prestataire_nom'] ?? '')), 'logo' => self::logo(), 'annee' => (int)substr(Dates::today(), 0, 4), 'peutReglages' => $u['role'] === 'admin'];
    }
    /** Photos de « Mon profil » des personnes demandées (au plus 60, seulement parmi celles que le demandeur voit). */
    public static function photos(array $u, $ids): array {
        self::exiger($u); $ok = array_flip(array_column(self::visibles($u), 'id')); $out = [];
        foreach (array_slice(is_array($ids) ? $ids : [], 0, 60) as $id) { $id = (string)$id; if (isset($ok[$id])) { $ph = Profil::photo($id); if ($ph !== '') $out[$id] = $ph; } }
        return $out;
    }
    public static function reglagesEnregistrer(array $u, $d): array {
        if ($u['role'] !== 'admin') throw httpErr('Réservé à l\'administrateur', 'FORBIDDEN'); $d = is_array($d) ? $d : [];
        $r = ['titre' => self::texte($d['titre'] ?? 'BADGE', 40), 'base' => self::texte($d['base'] ?? '', 60), 'structure' => self::texte($d['structure'] ?? '', 40), 'couleur' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($d['couleur'] ?? '')) ? $d['couleur'] : '#16598D',
            'qr' => !empty($d['qr']), 'photo' => !empty($d['photo']), 'formatNumero' => self::texte($d['formatNumero'] ?? '{base}-BADGE N° {nn}/{annee}', 60) ?: '{base}-BADGE N° {nn}/{annee}',
            'decalage' => ['x' => max(-10, min(10, (float)($d['decalage']['x'] ?? 0))), 'y' => max(-10, min(10, (float)($d['decalage']['y'] ?? 0)))], 'decalageVerso' => ['x' => max(-10, min(10, (float)($d['decalageVerso']['x'] ?? 0))), 'y' => max(-10, min(10, (float)($d['decalageVerso']['y'] ?? 0)))]];
        Props::set(self::CFG, json_encode($r)); return self::reglages();
    }
    /** Retient les numéros des badges qui viennent d'être imprimés (jamais plus que ce que la personne voit). */
    public static function historiser(array $u, $items): array {
        self::exiger($u); $ok = array_flip(array_column(self::visibles($u), 'id')); $h = self::histo(); $n = 0; $annee = (int)substr(Dates::today(), 0, 4);
        foreach (array_slice(is_array($items) ? $items : [], 0, 200) as $it) {
            if (!is_array($it) || !isset($ok[(string)($it['agent_id'] ?? '')]) || (int)($it['annee'] ?? 0) !== $annee) continue;
            $num = (int)($it['n'] ?? 0); if ($num < 1 || $num > 99999) continue;
            foreach ($h as $x) if ((int)($x['annee'] ?? 0) === $annee && (int)($x['n'] ?? 0) === $num) continue 2;   // numéro déjà pris cette année : on ne l'écrase pas
            $h[] = ['date' => gmdate('Y-m-d\TH:i:s\Z'), 'ref' => self::texte($it['ref'] ?? '', 90), 'n' => $num, 'annee' => $annee, 'agent_id' => (string)$it['agent_id'], 'nom' => self::texte($it['nom'] ?? '', 60), 'prenom' => self::texte($it['prenom'] ?? '', 60),
                'fonction' => self::texte($it['fonction'] ?? '', 80), 'entreprise' => self::texte($it['entreprise'] ?? '', 80), 'structure' => self::texte($it['structure'] ?? '', 40), 'contrat' => self::texte($it['contrat'] ?? '', 40), 'imprime_par' => $u['nom']];
            $n++;
        }
        if ($n) Props::set(self::HISTO, json_encode(array_slice($h, -self::MAX_HISTO)));
        return ['enregistres' => $n];
    }
}
