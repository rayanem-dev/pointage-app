<?php
/**
 * Où est enregistrée une adresse e-mail ? (Sijil Solo, étape 1.) Aucune donnée n'est dupliquée : l'adresse est cherchée, à la demande, dans la table des agents
 * de chaque entreprise de l'annuaire (et de l'espace éditeur), donc le résultat est toujours juste, même après une restauration ou un import.
 *
 *   resoudre($email) → ['etat' => 'entreprise', 'code', 'nom']                 une seule entreprise active : on l'affiche et la personne s'y connecte
 *                    | ['etat' => 'conflit', 'entreprises' => [{code, nom}]]    plusieurs entreprises actives : « E-mail déjà enregistré chez … »
 *                    | ['etat' => 'inactive', 'entreprises' => [{code, nom, raison}]]  enregistrée seulement chez des entreprises suspendues ou échues : message, jamais le solo
 *                    | ['etat' => 'solo']                                       aucune entreprise (agent désactivé = pas d'entreprise) : mode solo gratuit
 *
 * Entreprise « active » : statut essai ou actif, fin de licence absente ou non dépassée. Échue (même pendant les 30 jours de consultation seule) et suspendue = inactive.
 * Ignorés : la démonstration, les comptes désactivés, le matériel (véhicules). Les comptes « client » comptent comme les autres.
 */
final class EmailEspaces {
    /** Lignes de l'annuaire à interroger : l'espace éditeur (code ADMIN) et les entreprises, hors démonstration. */
    private static function espaces(): array {
        $out = [];
        foreach (Store::withPrefixe('', fn() => Store::readTable('Clients')) as $c) {
            if (($c['code'] ?? '') === '' || $c['code'] === Demo::CODE) continue;
            $out[] = $c;
        }
        return $out;
    }
    /** Raison pour laquelle une entreprise n'est pas active, ou '' si elle l'est. */
    public static function raison(array $c): string {
        if (($c['statut'] ?? '') === 'suspendu') return 'suspendue';
        $l = Tenants::licenceInfo($c);
        if ($l && $l['restant'] < 0) return $l['restant'] < -Tenants::GRACE_JOURS ? 'bloquee' : 'echue';
        return '';
    }
    /** Entreprises où l'adresse a un compte actif (sans tenir compte de l'état de l'entreprise) : [{code, nom, raison, cree_le}]. */
    public static function trouver(string $email): array {
        $email = mb_strtolower(trim($email)); if (!Format::validEmail($email)) return [];
        $pdo = Store::pdo(); $out = [];
        foreach (self::espaces() as $c) {
            $prefixe = (string)($c['classeur_id'] ?? '');
            if ($prefixe !== '' && !preg_match('/^c_[a-z0-9_-]{2,20}_$/', $prefixe)) continue;
            try {
                $st = $pdo->prepare('SELECT COUNT(*) FROM `' . $prefixe . 'agents` WHERE LOWER(TRIM(email)) = ? AND actif = ? AND type <> ?');
                $st->execute([$email, '1', 'vehicule']);
                $n = (int)$st->fetchColumn();
            } catch (Throwable $e) { continue; } // tables absentes (entreprise en cours de création ou supprimée)
            if ($n > 0) $out[] = ['code' => $prefixe === '' ? 'ADMIN' : $c['code'], 'nom' => $prefixe === '' ? 'Éditeur' : (string)$c['nom'], 'raison' => self::raison($c), 'cree_le' => (string)($c['cree_le'] ?? '')];
        }
        return $out;
    }
    /** Règle d'accès (voir l'en-tête). Réponse la même quelle que soit l'adresse, sans limite de temps mesurable : au moins 150 ms. */
    public static function resoudre($email): array {
        $t0 = microtime(true);
        $r = self::calculer((string)$email);
        $reste = 0.15 - (microtime(true) - $t0); if ($reste > 0) usleep((int)($reste * 1e6));
        return $r;
    }
    public static function calculer(string $email): array {
        $trouves = self::trouver($email);
        $actives = array_values(array_filter($trouves, fn($e) => $e['raison'] === ''));
        $vue = fn(array $e) => ['code' => $e['code'], 'nom' => $e['nom']];
        if (count($actives) === 1) return ['etat' => 'entreprise'] + $vue($actives[0]);
        if (count($actives) > 1) return ['etat' => 'conflit', 'entreprises' => array_map($vue, $actives)];
        if ($trouves) return ['etat' => 'inactive', 'entreprises' => array_map(fn($e) => $vue($e) + ['raison' => $e['raison']], $trouves)];
        return ['etat' => 'solo'];
    }
    /** Appel public (écran de connexion) : limité par adresse IP et au total ; rien n'est renvoyé hors multi-entreprises. */
    public static function appelPublic($email): ?array {
        if (!Tenants::multi()) return null;
        $ip = md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local'));
        if (!Format::allow('EM_' . $ip, 30, 60) || !Format::allow('EM_ALL', 1200, 3600)) throw httpErr('Trop de vérifications, réessayez dans une minute');
        return self::resoudre($email);
    }
    /** Contrôle à la création ou à la modification d'un agent : l'adresse est-elle déjà dans une AUTRE entreprise active ? (avertissement, jamais un refus ici). */
    public static function controle($email, string $codeActuel): array {
        $autres = array_values(array_filter(self::trouver((string)$email), fn($e) => $e['raison'] === '' && $e['code'] !== $codeActuel));
        return ['autres' => array_map(fn($e) => ['code' => $e['code'], 'nom' => $e['nom']], $autres)];
    }
}
