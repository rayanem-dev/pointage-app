<?php
/**
 * Sijil Solo, étape 6 : de l'espace personnel vers une entreprise.
 *  - Une entreprise ajoute l'adresse d'une personne qui a un compte solo : JAMAIS de fusion automatique. Une fois connectée chez l'entreprise, la personne peut
 *    « récupérer » (rotation, export de ses données personnelles, suppression du compte solo) après avoir saisi un code reçu sur l'adresse e-mail du compte :
 *    sans ce code, un administrateur qui crée un compte avec l'adresse de quelqu'un d'autre lirait ses données personnelles.
 *  - Les événements et congés personnels ne passent JAMAIS dans l'entreprise : ils ne sortent que vers la personne (export).
 *  - Passage au payant : l'éditeur crée l'entreprise avec l'adresse du compte solo comme administrateur (convertir) ; le compte solo est rattaché et le nouvel administrateur
 *    récupère son historique par le même transfert.
 */
final class SoloTransfert {
    const TTL = 1800;
    private static function cle(string $email): string { return 'STC_' . hash('sha256', $email); }
    private static function soloDe(array $u): ?array {
        if (!SoloAcces::actif() || ($u['type'] ?? '') === 'vehicule') return null;
        SoloEspace::schema();
        $st = Store::pdo()->prepare("SELECT * FROM `solos` WHERE email = ? AND etat IN ('actif', 'rattache') AND transfere_le IS NULL");
        $st->execute([mb_strtolower(trim((string)$u['email']))]); $s = $st->fetch();
        return $s ?: null;
    }
    /** Un compte solo attend-il cette personne ? (booléen seulement : ni rotation ni événement). */
    public static function etat(array $u): array { return ['disponible' => self::soloDe($u) !== null]; }
    public static function demander(array $u): array {
        $s = self::soloDe($u); if (!$s) throw httpErr('Aucun compte Sijil Solo à récupérer pour cette adresse');
        $email = mb_strtolower(trim((string)$u['email']));
        if (!Format::allow('STD_' . hash('sha256', $email), 3, 3600)) throw httpErr('Trop de demandes, réessayez dans une heure');
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::cle($email), json_encode(['h' => hash('sha256', $code . '|' . $email), 'n' => 0, 'agent' => $u['id'], 'societe' => Tenants::code()]), self::TTL);
        Mail::send(['to' => $email, 'subject' => 'Sijil Solo — code pour récupérer votre rotation / code to retrieve your rotation / رمز استرجاع مناوبتك', 'code' => $code,
            'body' => "Bonjour,\n\nVous venez de demander à récupérer votre espace personnel Sijil Solo depuis votre entreprise. Code de confirmation (valable 30 minutes) : $code\nSi ce n'est pas vous, ignorez ce message : rien ne sera transféré.\n\n---\nHello,\n\nYou asked to retrieve your personal Sijil Solo space from your company. Confirmation code (valid for 30 minutes): $code\nIf this was not you, ignore this message: nothing will be transferred.\n\n---\nمرحبًا،\n\nطلبتَ استرجاع مساحتك الشخصية في Sijil Solo من مؤسستك. رمز التأكيد (صالح 30 دقيقة): $code\nإذا لم تكن أنت فتجاهل هذه الرسالة."]);
        return ['envoye' => true];
    }
    /** opts : { code, rotation (défaut oui), export (défaut oui), supprimer (défaut non) }. */
    public static function accepter(array $u, $opts): array {
        $opts = is_array($opts) ? $opts : []; $s = self::soloDe($u); if (!$s) throw httpErr('Aucun compte Sijil Solo à récupérer pour cette adresse');
        $email = mb_strtolower(trim((string)$u['email'])); $k = self::cle($email); $j = json_decode((string)Cache::get($k), true);
        if (!is_array($j) || ($j['agent'] ?? '') !== $u['id'] || ($j['societe'] ?? '') !== Tenants::code()) throw httpErr('Code invalide ou expiré : demandez-en un nouveau', 'CODE');
        if ((int)$j['n'] >= 5) { Cache::remove($k); throw httpErr('Trop d\'essais : demandez un nouveau code', 'CODE'); }
        $j['n'] = (int)$j['n'] + 1; Cache::put($k, json_encode($j), self::TTL);
        if (!hash_equals((string)$j['h'], hash('sha256', trim((string)($opts['code'] ?? '')) . '|' . $email))) throw httpErr('Code incorrect', 'CODE');
        Cache::remove($k);
        $r = ['rotation' => null, 'export' => null, 'supprime' => false];
        if (($opts['export'] ?? true) !== false) $r['export'] = SoloEspace::exporter($s);
        Store::withLock(function () use ($u, $s, $opts, &$r) {
            if (($opts['rotation'] ?? true) !== false && $s['rotation'] !== '') {   // la rotation (jours de travail / de repos) devient celle de l'agent ; rien d'autre n'entre dans l'entreprise
                $all = Agents::list(); foreach ($all as $i => $a) if ($a['id'] === $u['id']) { $all[$i]['rotation'] = Agents::normRotation($s['rotation']); Store::writeTable('Agents', $all); $r['rotation'] = $s['rotation']; break; }
            }
            Store::pdo()->prepare('UPDATE `solos` SET etat = ?, transfere_le = ?, rattache_a = ? WHERE id = ?')->execute(['rattache', gmdate('Y-m-d H:i:s'), Tenants::code() ?: 'ADMIN', $s['id']]);
            if (!empty($opts['supprimer'])) { SoloEspace::supprimerCompte($s['id']); $r['supprime'] = true; }
        });
        return $r;
    }
    /** Éditeur : le compte solo de cette adresse devient une entreprise payante (l'adresse en est l'administrateur). */
    public static function convertir(array $u, $o): array {
        Tenants::requireOwner($u); $o = is_array($o) ? $o : [];
        if (!SoloAcces::actif()) throw httpErr("Sijil Solo n'est pas ouvert");
        $email = mb_strtolower(trim((string)($o['email'] ?? '')));
        if (!Format::validEmail($email) || $email === SoloEspace::DEMO_EMAIL) throw httpErr('Adresse e-mail invalide');
        SoloEspace::schema(); $st = Store::pdo()->prepare("SELECT * FROM `solos` WHERE email = ? AND etat = 'actif'"); $st->execute([$email]); $s = $st->fetch();
        if (!$s) throw httpErr('Aucun compte Sijil Solo actif pour cette adresse');
        if (EmailEspaces::calculer($email)['etat'] !== 'solo') throw httpErr('Cette adresse est déjà enregistrée dans une entreprise');
        $r = Tenants::creer(['code' => $o['code'] ?? '', 'nom' => $o['nom'] ?? '', 'admin_email' => $email, 'admin_nom' => $s['nom'] !== '' ? $s['nom'] : '', 'statut' => ($o['statut'] ?? '') === 'essai' ? 'essai' : 'actif', 'fin_licence' => (string)($o['fin_licence'] ?? ''), 'contact' => $email]);
        Store::pdo()->prepare('UPDATE `solos` SET etat = ?, rattache_a = ? WHERE id = ?')->execute(['rattache', $r['client']['code'], $s['id']]); // sa session solo s'arrête ; l'historique reste à récupérer par le transfert
        $r['solo'] = ['rattache' => true];
        return $r;
    }
}
