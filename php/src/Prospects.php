<?php
/**
 * Prospects : demandes d'essai déposées depuis la page d'accueil (formulaire public), suivies dans la console de l'éditeur
 * et transformées en client en essai en un clic. Miroir de appscript/Prospects.gs. Table commune « prospects » (hors espaces des sociétés).
 */
final class Prospects {
    const MAX_PAR_HEURE = 30;
    private static function all(): array { return Store::readTable('Prospects'); }
    private static function save(array $rows): void { Store::writeTable('Prospects', array_values($rows)); }
    private static function clip($v, int $n): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', (string)($v ?? ''))), 0, $n); }

    /** Dépôt public (aucune connexion) : champ piège, limite horaire, un seul dossier ouvert par e-mail. */
    public static function soumettre($raw): array {
        $raw = is_array($raw) ? $raw : [];
        if (self::clip($raw['site'] ?? '', 50) !== '') return ['ok' => true]; // champ piège rempli (robot) : on fait comme si tout allait bien
        $societe = self::clip($raw['societe'] ?? '', 80); $email = mb_strtolower(self::clip($raw['email'] ?? '', 120));
        if (mb_strlen($societe) < 2) throw httpErr('Indiquez le nom de votre société');
        if (!preg_match('/^\S+@\S+\.\S+$/', $email)) throw httpErr('Adresse e-mail invalide');
        if (!Format::allow('PROSP_RL', self::MAX_PAR_HEURE, 3600)) throw httpErr('Trop de demandes pour le moment, réessayez plus tard');
        $rows = self::all(); $open = null;
        foreach ($rows as $i => $p) if ($p['email'] === $email && ($p['statut'] === 'nouveau' || $p['statut'] === 'contacté')) { $open = $i; break; }
        $data = ['societe' => $societe, 'nom' => self::clip($raw['nom'] ?? '', 80), 'tel' => self::clip($raw['tel'] ?? '', 30), 'message' => self::clip($raw['message'] ?? '', 1000)];
        $isNew = $open === null; $now = gmdate('Y-m-d H:i');
        if (!$isNew) { foreach ($data as $k => $v) if ($v !== '') $rows[$open][$k] = $v; $rows[$open]['date'] = $now; }
        else $rows[] = ['id' => newId('P'), 'date' => $now, 'societe' => $societe, 'nom' => $data['nom'], 'email' => $email, 'tel' => $data['tel'], 'message' => $data['message'], 'statut' => 'nouveau', 'note' => '', 'client' => ''];
        self::save($rows);
        if ($isNew) {
            try {
                $to = Tenants::contact()['email'];
                if ($to) Mail::send(['to' => $to, 'replyTo' => $email, 'subject' => "[Sijil] Demande d'essai — " . $societe,
                    'body' => "Nouvelle demande d'essai\n\nSociété : $societe\nContact : {$data['nom']} <$email>\nTéléphone : {$data['tel']}\n\n{$data['message']}\n\n(Console → Prospects pour créer l'essai.)"]);
            } catch (Throwable $e) { error_log('Prospect non notifié : ' . $e->getMessage()); }
        }
        return ['ok' => true];
    }
    public static function list(array $user): array {
        Tenants::requireOwner($user);
        $rows = self::all(); usort($rows, fn($a, $b) => strcmp($b['date'], $a['date']));
        return $rows;
    }
    public static function update(array $user, $id, $patch): array {
        Tenants::requireOwner($user); $patch = is_array($patch) ? $patch : [];
        $rows = self::all(); $k = null;
        foreach ($rows as $i => $x) if ($x['id'] === $id) { $k = $i; break; }
        if ($k === null) throw httpErr('Demande introuvable');
        if (isset($patch['statut'])) { if (!in_array($patch['statut'], ['nouveau', 'contacté', 'converti', 'rejeté'], true)) throw httpErr('Statut invalide'); $rows[$k]['statut'] = $patch['statut']; }
        if (isset($patch['note'])) $rows[$k]['note'] = self::clip($patch['note'], 500);
        self::save($rows);
        return $rows[$k];
    }
    /** Prospect -> client en essai (30 jours par défaut), avec message de bienvenue ; envoi facultatif par e-mail au prospect. */
    public static function convertir(array $user, $id, $o): array {
        Tenants::requireOwner($user); $o = is_array($o) ? $o : [];
        $p = null; foreach (self::all() as $x) if ($x['id'] === $id) { $p = $x; break; }
        if (!$p) throw httpErr('Demande introuvable');
        if ($p['statut'] === 'converti') throw httpErr('Cette demande est déjà transformée en client (' . $p['client'] . ')');
        $jours = max(1, min(365, (int)($o['jours'] ?? 0) ?: 30));
        $res = Tenants::create($user, ['code' => $o['code'] ?? '', 'nom' => $p['societe'], 'admin_email' => $p['email'], 'admin_nom' => $p['nom'], 'contact' => $p['tel'], 'statut' => 'essai', 'fin_licence' => Dates::addDays(Dates::today(), $jours)]);
        $rows = self::all();
        foreach ($rows as $i => $x) if ($x['id'] === $id) { $rows[$i]['statut'] = 'converti'; $rows[$i]['client'] = $res['client']['code']; }
        self::save($rows);
        $envoye = false;
        if (!empty($o['envoyer'])) {
            $reply = Tenants::contact()['email'];
            Mail::send(['to' => $p['email'], 'replyTo' => $reply ?: null, 'cta' => ['label' => 'Ouvrir Sijil', 'url' => Mail::shell()], 'subject' => 'Votre essai Sijil — ' . $p['societe'],
                'body' => $res['message'] . "\n\nEssai gratuit jusqu'au " . implode('/', array_reverse(explode('-', $res['client']['fin_licence']))) . '.']);
            $envoye = true;
        }
        return ['client' => $res['client'], 'admin' => $res['admin'], 'message' => $res['message'], 'envoye' => $envoye];
    }
}
