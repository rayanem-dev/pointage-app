<?php
/**
 * « Mon profil » d'un compte d'entreprise (agent, responsable, administrateur, client) : photo en pastille que la personne choisit elle-même ; nom, date de naissance
 * et reliquat de départ en LECTURE SEULE (c'est l'entreprise qui les tient : l'agent demande une régularisation à son responsable, il ne les modifie pas).
 *  - la date de naissance est celle de la fiche RH de l'entreprise (rien d'autre de la fiche n'est renvoyé) ;
 *  - le reliquat de départ est le solde (T − CR) d'ouverture fixé par l'entreprise (Agents.reliquat_depart), ajouté au reliquat calculé par Sijil ;
 *  - la photo est gardée dans les propriétés de l'entreprise (Props PHOTO_<id>), jamais dans la table des agents (elle alourdirait chaque liste).
 */
final class Profil {
    const MAX_OCTETS = 61440;
    private static function cle(string $id): string { return 'PHOTO_' . $id; }
    public static function photo(string $agentId): string { return (string)(Props::get(self::cle($agentId)) ?? ''); }
    public static function moi(array $u): array {
        $n = ''; foreach (Store::readTable('FichesRH') as $x) if (($x['agent_id'] ?? '') === $u['id']) $n = (string)($x['date_naissance'] ?? '');
        $a = Agents::get($u['id']) ?? $u;
        return ['nom' => $a['nom'], 'email' => $a['email'], 'role' => $a['role'], 'fonction' => $a['fonction'], 'naissance' => Dates::isDate($n) ? $n : '', 'reliquat_depart' => (int)($a['reliquat_depart'] ?? 0),
            'regularisation' => in_array($u['role'], ['agent', 'chef'], true), 'photo' => self::photo($u['id'])];
    }
    /** Photo en pastille : '' la retire ; image JPEG / PNG / WebP ≤ 60 Ko et 600 px (réduite par l'écran avant l'envoi). */
    public static function photoEnregistrer(array $u, $p): array {
        $p = (string)$p;
        if ($p !== '') {
            if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $p, $m)) throw httpErr('Photo : image JPEG, PNG ou WebP attendue');
            $bin = base64_decode($m[2], true); if ($bin === false || strlen($bin) > self::MAX_OCTETS) throw httpErr('Photo trop lourde (60 Ko au plus) : réessayez avec une autre image');
            $i = @getimagesizefromstring($bin); if (!$i || !in_array($i['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $i[0] > 600 || $i[1] > 600) throw httpErr('Photo illisible ou trop grande (600 px au plus)');
            Props::set(self::cle($u['id']), $p);
        } else Props::delete(self::cle($u['id']));
        return ['photo' => $p];
    }
    /** Demande de régularisation (nom, date de naissance, reliquat de départ) : une demande ordinaire de type « regularisation », traitée par le responsable ou l'administrateur. */
    public static function regularisation(array $u, $d): array {
        $d = is_array($d) ? $d : []; $champ = (string)($d['champ'] ?? '');
        $lib = ['nom' => 'Nom', 'naissance' => 'Date de naissance', 'reliquat' => 'Reliquat de départ', 'autre' => 'Autre'];
        if (!isset($lib[$champ])) throw httpErr('Indiquez ce qu\'il faut corriger');
        if (!in_array($u['role'], ['agent', 'chef'], true)) throw httpErr("Seuls les agents et responsables d'équipe font une demande : contactez votre administrateur", 'FORBIDDEN');
        $souhait = mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', (string)($d['souhaite'] ?? ''))), 0, 120); $com = mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', (string)($d['message'] ?? ''))), 0, 250);
        if ($souhait === '') throw httpErr('Indiquez la valeur correcte');
        if ($champ === 'naissance' && !Dates::isDate($souhait)) throw httpErr('Date de naissance invalide');
        if ($champ === 'reliquat' && !preg_match('/^[-+−]?\d{1,4}$/u', $souhait)) throw httpErr('Reliquat : un nombre de jours entier, positif ou négatif');
        $actuel = $champ === 'nom' ? $u['nom'] : ($champ === 'reliquat' ? (string)(int)($u['reliquat_depart'] ?? 0) : ($champ === 'naissance' ? (self::moi($u)['naissance'] ?: 'non renseignée') : '—'));
        $msg = 'Régularisation — ' . $lib[$champ] . ' : actuel « ' . $actuel . ' », souhaité « ' . $souhait . ' »' . ($com !== '' ? '. ' . $com : '');
        return Demandes::create($u, ['type' => 'regularisation', 'objet' => 'Régularisation : ' . $lib[$champ], 'message' => $msg], true);
    }
}
