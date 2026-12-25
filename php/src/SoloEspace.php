<?php
/**
 * Sijil Solo, étape 3 : l'espace d'une personne seule (rotation, congés, événements personnels), dans la même base mais SANS aucun lien avec les entreprises.
 *
 * Isolation :
 *  - session propre : le jeton désigne « SOLO|<id> » dans la table cache ; le répartiteur (Rpc::call) n'accepte une session solo que pour les appels marqués `'solo' => true`
 *    (jamais pour un appel d'entreprise, même sans contrôle de rôle), et refuse tout jeton d'entreprise sur un appel solo (rôle « solo » exigé) ;
 *  - chaque requête est limitée à l'identifiant du compte solo de la session : aucune donnée d'un autre compte, aucune table d'entreprise n'est lue ;
 *  - l'adresse est revérifiée toutes les 24 h : si une entreprise l'a ajoutée entre-temps, le compte passe « rattaché » et la session s'arrête (le transfert viendra plus tard).
 * Tables communes (créées au premier usage, hors sauvegardes d'entreprise) : solos, solo_evenements, solo_conges.
 */
final class SoloEspace {
    const SESSION_SECONDS = 2592000;   // 30 jours
    const DEMO_EMAIL = 'demo@solo.sijil.invalid';   // compte fictif partagé, en lecture seule ; jamais compté, sauvegardé à part, supprimé ni converti
    const MAX_EVENEMENTS = 200; const MAX_CONGES = 100; const MAX_JOURS_CONGE = 120;
    private static bool $pret = false;

    public static function schema(): void {
        if (self::$pret) return;
        $pdo = Store::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solos` (
            `id` CHAR(16) NOT NULL PRIMARY KEY, `email` VARCHAR(120) NOT NULL, `nom` VARCHAR(80) NOT NULL DEFAULT "", `rotation` VARCHAR(9) NOT NULL DEFAULT "",
            `depuis` DATE NULL, `statut` CHAR(1) NOT NULL DEFAULT "T", `langue` CHAR(2) NOT NULL DEFAULT "fr", `etat` VARCHAR(10) NOT NULL DEFAULT "actif",
            `cree_le` DATETIME NOT NULL, `derniere_connexion` DATETIME NOT NULL, `verifie_le` DATETIME NOT NULL, UNIQUE KEY `u_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solo_evenements` (
            `id` CHAR(16) NOT NULL PRIMARY KEY, `solo_id` CHAR(16) NOT NULL, `jour` DATE NOT NULL, `libelle` VARCHAR(80) NOT NULL, `type` VARCHAR(12) NOT NULL DEFAULT "autre", `annuel` CHAR(1) NOT NULL DEFAULT "0",
            KEY `k_solo` (`solo_id`, `jour`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solo_conges` (
            `id` CHAR(16) NOT NULL PRIMARY KEY, `solo_id` CHAR(16) NOT NULL, `du` DATE NOT NULL, `au` DATE NOT NULL, `libelle` VARCHAR(80) NOT NULL DEFAULT "",
            KEY `k_solo` (`solo_id`, `du`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solo_jours` (
            `solo_id` CHAR(16) NOT NULL, `jour` DATE NOT NULL, `statut` VARCHAR(3) NOT NULL, PRIMARY KEY (`solo_id`, `jour`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solo_segments` (
            `solo_id` CHAR(16) NOT NULL, `depuis` DATE NOT NULL, `statut` CHAR(1) NOT NULL, PRIMARY KEY (`solo_id`, `depuis`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE IF NOT EXISTS `solo_modifs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY, `solo_id` CHAR(16) NOT NULL, `numero` INT NOT NULL, `cree_le` DATETIME NOT NULL, `debut` DATE NOT NULL, `reprise_le` DATE NOT NULL, `reprise` CHAR(1) NOT NULL,
            `periodes` TEXT NOT NULL, `motif` VARCHAR(120) NOT NULL DEFAULT "", `avant` MEDIUMTEXT NOT NULL, `statut` VARCHAR(10) NOT NULL DEFAULT "appliquee", KEY `k_solo` (`solo_id`, `numero`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $col = $pdo->query("SHOW COLUMNS FROM `solos` LIKE 'avert_le'")->fetch();
        if (!$col) $pdo->exec('ALTER TABLE `solos` ADD COLUMN `avert_le` DATETIME NULL');
        foreach (['transfere_le' => 'DATETIME NULL', 'rattache_a' => 'VARCHAR(20) NULL', 'naissance' => 'DATE NULL', 'photo' => 'MEDIUMTEXT NULL', 'mdp' => 'VARCHAR(100) NULL', 'entreprise' => 'VARCHAR(80) NULL', 'departement' => 'VARCHAR(80) NULL', 'reliquat_depart' => 'INT NOT NULL DEFAULT 0', 'nom_famille' => 'VARCHAR(80) NULL', 'matricule' => 'VARCHAR(30) NULL', 'fonction' => 'VARCHAR(80) NULL', 'ville' => 'VARCHAR(60) NULL', 'entete' => 'VARCHAR(400) NULL', 'sign_decision' => 'VARCHAR(80) NULL', 'sign_avis' => 'VARCHAR(80) NULL'] as $c => $def) if (!$pdo->query("SHOW COLUMNS FROM `solos` LIKE '$c'")->fetch()) $pdo->exec('ALTER TABLE `solos` ADD COLUMN `' . $c . '` ' . $def);
        self::$pret = true;
    }
    private static function maintenant(): string { return gmdate('Y-m-d H:i:s'); }
    private static function cleSession(string $token): string { return 'S_' . hash('sha256', $token); }

    // ----- sessions -----
    /** Session solo désignée par ce jeton (ou null si ce n'est pas une session solo). Lève « Session expirée » si le compte n'existe plus ou n'est plus libre. */
    public static function depuisJeton($token): ?array {
        if (!$token) return null;
        $v = Cache::get(self::cleSession((string)$token));
        if ($v === null || strpos($v, 'SOLO|') !== 0) return null;
        if (!SoloAcces::actif()) throw httpErr('Session expirée', 'SESSION'); // interrupteur général : solo_actif retiré = toutes les sessions solo s'arrêtent
        self::schema();
        $s = self::ligne(substr($v, 5));
        if (!$s || $s['etat'] !== 'actif') throw httpErr('Session expirée', 'SESSION');
        if (strtotime($s['verifie_le'] . ' UTC') < time() - 86400) {   // l'adresse est-elle toujours libre ?
            if (EmailEspaces::calculer($s['email'])['etat'] !== 'solo') {
                Store::pdo()->prepare('UPDATE `solos` SET etat = ? WHERE id = ?')->execute(['rattache', $s['id']]);
                throw httpErr('Session expirée', 'SESSION');
            }
            Store::pdo()->prepare('UPDATE `solos` SET verifie_le = ? WHERE id = ?')->execute([self::maintenant(), $s['id']]);
        }
        if (strtotime($s['derniere_connexion'] . ' UTC') < time() - 86400 || $s['avert_le'] !== null) // activité : repousse la suppression des comptes dormants
            Store::pdo()->prepare('UPDATE `solos` SET derniere_connexion = ?, avert_le = NULL WHERE id = ?')->execute([self::maintenant(), $s['id']]);
        return self::utilisateur($s);
    }
    /** Ouvre (ou crée) le compte solo d'une adresse confirmée et renvoie { token, user }. */
    public static function ouvrirSession(string $email): array {
        self::schema();
        $email = mb_strtolower(trim($email)); $pdo = Store::pdo();
        $st = $pdo->prepare('SELECT * FROM `solos` WHERE email = ?'); $st->execute([$email]); $s = $st->fetch();
        if ($s && $s['etat'] !== 'actif') {   // rattaché à une entreprise : le compte ne se rouvre que si l'adresse est de nouveau libre (agent désactivé, entreprise supprimée) ; son historique est alors intact
            if (EmailEspaces::calculer($email)['etat'] !== 'solo') throw httpErr("Cette adresse est maintenant enregistrée dans une entreprise : connectez-vous chez elle", 'LIEN');
            $pdo->prepare("UPDATE `solos` SET etat = 'actif', rattache_a = NULL, transfere_le = NULL WHERE id = ?")->execute([$s['id']]); $s['etat'] = 'actif';
        }
        if (!$s) {
            if ((int)$pdo->query('SELECT COUNT(*) FROM `solos` WHERE email <> "' . self::DEMO_EMAIL . '"')->fetchColumn() >= (int)conf('solo_max', 5000)) throw httpErr("Sijil Solo est complet pour le moment : réessayez plus tard");
            $id = bin2hex(random_bytes(8)); $now = self::maintenant();
            $pdo->prepare('INSERT INTO `solos` (id, email, nom, cree_le, derniere_connexion, verifie_le) VALUES (?,?,?,?,?,?)')->execute([$id, $email, '', $now, $now, $now]);
            $s = self::ligne($id);
        } else $pdo->prepare('UPDATE `solos` SET derniere_connexion = ?, verifie_le = ?, avert_le = NULL WHERE id = ?')->execute([self::maintenant(), self::maintenant(), $s['id']]);
        $token = bin2hex(random_bytes(32));
        Cache::put(self::cleSession($token), 'SOLO|' . $s['id'], self::SESSION_SECONDS);
        return ['token' => $token, 'user' => self::utilisateur($s)];
    }
    /** Démonstration : compte fictif partagé, en LECTURE SEULE (le répartiteur refuse tout appel d'écriture), données relatives à la date du jour, remises en place une fois par jour. */
    public static function ouvrirDemo(): array {
        self::schema(); $pdo = Store::pdo(); $auj = Dates::today();
        $st = $pdo->prepare('SELECT * FROM `solos` WHERE email = ?'); $st->execute([self::DEMO_EMAIL]); $s = $st->fetch();
        $nowT = self::maintenant();
        if (!$s) { $id = bin2hex(random_bytes(8)); $pdo->prepare('INSERT INTO `solos` (id, email, nom, cree_le, derniere_connexion, verifie_le) VALUES (?,?,?,?,?,?)')->execute([$id, self::DEMO_EMAIL, 'Démo', $nowT, $nowT, $nowT]); $s = self::ligne($id); }
        if (substr((string)$s['derniere_connexion'], 0, 10) !== $auj || $s['rotation'] === '') {   // remise en place du jeu d'essai (une fois par jour)
            foreach (['solo_evenements', 'solo_conges', 'solo_jours', 'solo_segments', 'solo_modifs'] as $t) $pdo->prepare('DELETE FROM `' . $t . '` WHERE solo_id = ?')->execute([$s['id']]);
            $pdo->prepare('UPDATE `solos` SET nom = ?, rotation = ?, depuis = ?, statut = ?, langue = ?, etat = ?, derniere_connexion = ?, verifie_le = ? WHERE id = ?')->execute(['Démo', '14/14', Dates::addDays($auj, -5), 'T', 'fr', 'actif', $nowT, $nowT, $s['id']]);
            $ev = $pdo->prepare('INSERT INTO `solo_evenements` (id, solo_id, jour, libelle, type, annuel) VALUES (?,?,?,?,?,?)');
            foreach ([[3, 'Dîner de famille', 'autre', '0'], [9, 'Anniversaire de Sara', 'anniversaire', '1'], [20, 'Aïd', 'fete', '0']] as [$j, $l, $t, $a]) $ev->execute([bin2hex(random_bytes(8)), $s['id'], Dates::addDays($auj, $j), $l, $t, $a]);
            $pdo->prepare('INSERT INTO `solo_conges` (id, solo_id, du, au, libelle) VALUES (?,?,?,?,?)')->execute([bin2hex(random_bytes(8)), $s['id'], Dates::addDays($auj, 12), Dates::addDays($auj, 16), 'Vacances']);
            $s = self::ligne($s['id']);
        }
        $token = bin2hex(random_bytes(32)); Cache::put(self::cleSession($token), 'SOLO|' . $s['id'], 7200);
        return ['token' => $token, 'user' => self::utilisateur($s)];
    }
    public static function deconnecter($token): void { if ($token) { Cache::remove(self::cleSession((string)$token)); Cache::remove(self::cleMdp((string)$token)); } }

    // ----- mot de passe facultatif (le lien de confirmation par e-mail et Google restent possibles) -----
    private static function cleMdp(string $token): string { return 'SP_' . hash('sha256', $token); }
    /** Connexion par e-mail + mot de passe. Réponse volontairement identique que le compte existe ou non (aucune fuite) ; limites : 10 essais / heure / adresse, 30 / heure / IP. */
    public static function connexionMotDePasse($email, $mdp): array {
        self::schema(); $email = mb_strtolower(trim((string)$email)); $mdp = (string)$mdp;
        if (!Format::allow('SLM_' . md5($email), 10, 3600) || !Format::allow('SLMI_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local')), 30, 3600)) throw httpErr('Trop de tentatives, réessayez plus tard');
        $st = Store::pdo()->prepare('SELECT id, mdp, etat FROM `solos` WHERE email = ?'); $st->execute([$email]); $s = $st->fetch();
        $hash = ($s && !empty($s['mdp'])) ? $s['mdp'] : '$2y$10$gFuyUKP79.1pcOF5qMDyyOu2nlaSw4z14uFMDpm41j7Uey3YN8Zei'; // calcul factice : même durée
        $ok = password_verify($mdp, $hash) && $s && !empty($s['mdp']) && $s['etat'] === 'actif' && $email !== self::DEMO_EMAIL;
        if (!$ok || EmailEspaces::calculer($email)['etat'] !== 'solo') throw httpErr('E-mail ou mot de passe incorrect, ou aucun mot de passe défini : utilisez le lien de confirmation');
        $r = self::ouvrirSession($email);
        Cache::put(self::cleMdp($r['token']), '1', self::SESSION_SECONDS);
        return $r;
    }
    /** Définit, change ou retire (nouveau vide) le mot de passe. Si un mot de passe existe et que la session est ouverte avec lui, l'ancien est exigé ; ouverte par lien ou Google (adresse prouvée à l'instant), il peut être réinitialisé sans l'ancien. */
    public static function motDePasseEnregistrer(array $u, $ancien, $nouveau, $token): array {
        if (!empty($u['demo'])) throw httpErr('Indisponible dans la démonstration', 'DEMO');
        self::schema(); $nouveau = (string)$nouveau; $pdo = Store::pdo();
        $st = $pdo->prepare('SELECT mdp FROM `solos` WHERE id = ?'); $st->execute([$u['id']]); $actuel = (string)($st->fetchColumn() ?: '');
        if ($actuel !== '' && Cache::get(self::cleMdp((string)$token)) !== null) {
            if (!Format::allow('SLA_' . $u['id'], 10, 3600)) throw httpErr('Trop de tentatives, réessayez plus tard');
            if (!password_verify((string)$ancien, $actuel)) throw httpErr('Mot de passe actuel incorrect');
        }
        if ($nouveau === '') { $pdo->prepare('UPDATE `solos` SET mdp = NULL WHERE id = ?')->execute([$u['id']]); return ['mdp' => false]; }
        if (mb_strlen($nouveau) < 8) throw httpErr('Le mot de passe doit faire au moins 8 caractères');
        if (strlen($nouveau) > 72) throw httpErr('Mot de passe trop long (72 caractères au plus)');
        $pdo->prepare('UPDATE `solos` SET mdp = ? WHERE id = ?')->execute([password_hash($nouveau, PASSWORD_DEFAULT), $u['id']]);
        return ['mdp' => true];
    }

    private static function ligne(string $id): ?array { $st = Store::pdo()->prepare('SELECT id, email, nom, rotation, depuis, statut, langue, etat, cree_le, derniere_connexion, verifie_le, avert_le, transfere_le, rattache_a, naissance, entreprise, departement, reliquat_depart, nom_famille, matricule, fonction, ville, entete, sign_decision, sign_avis FROM `solos` WHERE id = ?'); $st->execute([$id]); $r = $st->fetch(); return $r ?: null; } // jamais la photo : elle n'est lue que par soloMoi
    private static function utilisateur(array $s): array {
        return ['id' => $s['id'], 'role' => 'solo', 'email' => $s['email'], 'nom' => $s['nom'], 'langue' => $s['langue'], 'rotation' => $s['rotation'], 'depuis' => $s['depuis'] ?? '', 'statut' => $s['statut'], 'configure' => $s['rotation'] !== '' && !empty($s['depuis']), 'naissance' => (string)($s['naissance'] ?? ''), 'entreprise' => (string)($s['entreprise'] ?? ''), 'departement' => (string)($s['departement'] ?? ''), 'reliquat_depart' => (int)($s['reliquat_depart'] ?? 0), 'nom_famille' => (string)($s['nom_famille'] ?? ''), 'matricule' => (string)($s['matricule'] ?? ''), 'fonction' => (string)($s['fonction'] ?? ''), 'ville' => (string)($s['ville'] ?? ''), 'entete' => (string)($s['entete'] ?? ''), 'sign_decision' => (string)($s['sign_decision'] ?? ''), 'sign_avis' => (string)($s['sign_avis'] ?? ''), 'demo' => $s['email'] === self::DEMO_EMAIL];
    }

    // ----- profil et rotation -----
    public static function moi(array $u): array {
        $st = Store::pdo()->prepare('SELECT photo, (mdp IS NOT NULL AND mdp <> "") AS a_mdp FROM `solos` WHERE id = ?'); $st->execute([$u['id']]); $r = $st->fetch();
        return $u + ['photo' => (string)($r['photo'] ?? ''), 'mdp' => !empty($r['a_mdp'])];
    }
    /** Profil minimal : prénom, date de naissance, photo en pastille (image ≤ 60 Ko, JPEG / PNG / WebP, 600 px au plus ; '' la retire ; absent = inchangée). */
    public static function profilEnregistrer(array $u, $d): array {
        $d = is_array($d) ? $d : []; $set = []; $val = [];
        if (array_key_exists('nom', $d)) { $set[] = 'nom = ?'; $val[] = self::nettoyer($d['nom'], 80); }
        if (array_key_exists('naissance', $d)) {
            $n = trim((string)$d['naissance']);
            if ($n !== '' && (!Dates::isDate($n) || $n < '1900-01-01' || $n > Dates::today())) throw httpErr('Date de naissance invalide');
            $set[] = 'naissance = ?'; $val[] = $n === '' ? null : $n;
        }
        if (array_key_exists('reliquat_depart', $d)) {
            $r = trim((string)$d['reliquat_depart']); $v = $r === '' ? 0 : filter_var($r, FILTER_VALIDATE_INT);
            if ($v === false || $v < -365 || $v > 365) throw httpErr('Reliquat de départ : un nombre entier de jours, de −365 à 365');
            $set[] = 'reliquat_depart = ?'; $val[] = $v;
        }
        foreach (['nom_famille' => 80, 'matricule' => 30, 'fonction' => 80, 'ville' => 60, 'sign_decision' => 80, 'sign_avis' => 80] as $c => $max) if (array_key_exists($c, $d)) { $v = self::nettoyer($d[$c], $max); $set[] = $c . ' = ?'; $val[] = $v === '' ? null : $v; }
        if (array_key_exists('entete', $d)) {   // en-tête de l'organisme : 4 lignes de 60 caractères au plus (affichées en haut des documents)
            $lignes = []; foreach (preg_split('/\r?\n/', (string)$d['entete']) as $l) { $l = self::nettoyer($l, 60); if ($l !== '') $lignes[] = $l; if (count($lignes) >= 4) break; }
            $set[] = 'entete = ?'; $val[] = $lignes ? implode("\n", $lignes) : null;
        }
        foreach (['entreprise', 'departement'] as $c) if (array_key_exists($c, $d)) { $v = self::nettoyer($d[$c], 80); $set[] = $c . ' = ?'; $val[] = $v === '' ? null : $v; }
        if (array_key_exists('photo', $d)) {
            $p = (string)$d['photo'];
            if ($p !== '') {
                if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $p, $m)) throw httpErr('Photo : image JPEG, PNG ou WebP attendue');
                $bin = base64_decode($m[2], true); if ($bin === false || strlen($bin) > 61440) throw httpErr('Photo trop lourde (60 Ko au plus) : elle est réduite automatiquement, réessayez avec une autre image');
                $i = @getimagesizefromstring($bin); if (!$i || !in_array($i['mime'], ['image/jpeg', 'image/png', 'image/webp'], true) || $i[0] > 600 || $i[1] > 600 || $i[0] < 1) throw httpErr('Photo illisible ou trop grande (600 px au plus)');
            }
            $set[] = 'photo = ?'; $val[] = $p === '' ? null : $p;
        }
        if ($set) { $val[] = $u['id']; Store::pdo()->prepare('UPDATE `solos` SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($val); }
        return self::moi(self::utilisateur(self::ligne($u['id'])));
    }
    private static function nettoyer($v, int $n): string { return mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', (string)($v ?? ''))), 0, $n); }
    public static function rotationEnregistrer(array $u, $d): array {
        $d = is_array($d) ? $d : []; $pdo = Store::pdo(); $set = []; $val = [];
        if (array_key_exists('rotation', $d) || array_key_exists('statut', $d) || array_key_exists('depuis', $d)) {
            $rot = (string)($d['rotation'] ?? ''); $statut = (string)($d['statut'] ?? ''); $depuis = (string)($d['depuis'] ?? '');
            if (!preg_match('/^(\d{1,3})\/(\d{1,3})$/', $rot, $m) || (int)$m[1] < 1 || (int)$m[2] < 1 || (int)$m[1] > 120 || (int)$m[2] > 120) throw httpErr('Rotation : jours de travail et de repos de 1 à 120 (ex. 4/4, 14/14, 28/28)');
            if ($statut !== 'T' && $statut !== 'R') throw httpErr('Indiquez si vous êtes au travail ou en repos');
            if (isset($d['reliquat']) && $d['reliquat'] !== '' && $d['reliquat'] !== null) $depuis = Dates::today(); // calculée plus bas à partir du reliquat
            if (!Dates::isDate($depuis) || $depuis < '2000-01-01' || $depuis > Dates::addDays(Dates::today(), 366)) throw httpErr('Date de début de la période en cours invalide');
            // reliquat de départ : « il me reste N jours dans la période en cours (aujourd'hui compris) » remplace la date de début
            if (isset($d['reliquat']) && $d['reliquat'] !== '' && $d['reliquat'] !== null) {
                $tot = $statut === 'T' ? (int)$m[1] : (int)$m[2]; $rel = filter_var($d['reliquat'], FILTER_VALIDATE_INT);
                if ($rel === false || $rel < 1 || $rel > $tot) throw httpErr('Reliquat : de 1 à ' . $tot . ' jour(s) restant(s) dans la période en cours');
                $depuis = Dates::addDays(Dates::today(), -($tot - $rel));
            }
            $set[] = 'rotation = ?'; $val[] = (int)$m[1] . '/' . (int)$m[2]; $set[] = 'depuis = ?'; $val[] = $depuis; $set[] = 'statut = ?'; $val[] = $statut;
            $pdo->prepare('DELETE FROM `solo_segments` WHERE solo_id = ?')->execute([$u['id']]); self::$segCache = []; // une nouvelle rotation de départ efface les décalages
        }
        if (array_key_exists('nom', $d)) { $set[] = 'nom = ?'; $val[] = self::nettoyer($d['nom'], 80); }
        if (array_key_exists('langue', $d)) { if (!in_array($d['langue'], ['fr', 'en', 'ar'], true)) throw httpErr('Langue inconnue'); $set[] = 'langue = ?'; $val[] = $d['langue']; }
        if ($set) { $val[] = $u['id']; $pdo->prepare('UPDATE `solos` SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($val); }
        return self::utilisateur(self::ligne($u['id']));
    }

    // ----- calendrier -----
    private static $segCache = [];
    /** Décalages de rotation (voir `simulation`) : à partir de `depuis`, la rotation repart par `statut`. */
    private static function segments(string $id): array {
        if (!isset(self::$segCache[$id])) { $st = Store::pdo()->prepare('SELECT DATE_FORMAT(depuis, "%Y-%m-%d") AS depuis, statut FROM `solo_segments` WHERE solo_id = ? ORDER BY depuis'); $st->execute([$id]); self::$segCache[$id] = $st->fetchAll(); }
        return self::$segCache[$id];
    }
    /** Statut prévu (T travail, R repos) à une date, d'après la période de rotation en vigueur (début d'origine, puis chaque décalage enregistré). */
    public static function statutLe(array $u, string $date): string {
        [$jt, $jr] = array_map('intval', explode('/', $u['rotation'])); $c = $jt + $jr; $depuis = $u['depuis']; $statut = $u['statut'];
        foreach (($u['id'] ?? '') === '' ? [] : self::segments($u['id']) as $sg) { if ($sg['depuis'] <= $date) { $depuis = $sg['depuis']; $statut = $sg['statut']; } else break; }
        $pos = ((Dates::diffDays($depuis, $date) % $c) + $c) % $c;
        return $statut === 'T' ? ($pos < $jt ? 'T' : 'R') : ($pos < $jr ? 'R' : 'T');
    }
    /** Modifications de jours (T, R, ABS) entre deux dates : [date => statut]. */
    private static function modifsJours(string $id, string $du, string $au): array {
        $st = Store::pdo()->prepare('SELECT DATE_FORMAT(jour, "%Y-%m-%d") AS jour, statut FROM `solo_jours` WHERE solo_id = ? AND jour BETWEEN ? AND ?'); $st->execute([$id, $du, $au]);
        $m = []; foreach ($st->fetchAll() as $r) $m[$r['jour']] = $r['statut']; return $m;
    }
    /** Lettres T / R de `n` jours à partir de `du` : rotation + décalages + jours modifiés en T ou R (une absence ne change pas le rythme). */
    public static function lettres(array $u, string $du, int $n): string {
        if (!$u['configure']) return str_repeat('.', $n);
        $mj = self::modifsJours($u['id'], $du, Dates::addDays($du, $n - 1)); $out = '';
        for ($i = 0; $i < $n; $i++) { $d = Dates::addDays($du, $i); $x = $mj[$d] ?? ''; $out .= ($x === 'T' || $x === 'R') ? $x : self::statutLe($u, $d); }
        return $out;
    }
    /** Situation du jour : { statut, jour, total, restants, prochain: { statut, date }, solde } (jours restants jour même compris) ; le bloc est lu dans le planning réel (décalages et jours modifiés compris). */
    public static function compteur(array $u, string $aujourdhui): ?array {
        if (!$u['configure']) return null;
        if ($aujourdhui < $u['depuis']) return ['avant' => true, 'debut' => $u['depuis']];
        $g = self::lettres($u, Dates::addDays($aujourdhui, -400), 801); $i = 400; $c = $g[$i];
        $a = $i; while ($a > 0 && $g[$a - 1] === $c) $a--; $b = $i; while ($b < 800 && $g[$b + 1] === $c) $b++;
        return ['statut' => $c, 'jour' => $i - $a + 1, 'total' => $b - $a + 1, 'restants' => $b - $i + 1, 'prochain' => ['statut' => $c === 'T' ? 'R' : 'T', 'date' => Dates::addDays($aujourdhui, $b - $i + 1)]];
    }
    /** Totaux depuis le début de la rotation jusqu'à `$jusqua` : jours de travail (T), de repos ou de congé (CR) et d'absence (ABS) ; le solde ajoute le reliquat de départ. */
    public static function cumul(array $u, ?string $jusqua = null): array {
        $rel = (int)($u['reliquat_depart'] ?? 0); $fin = $jusqua ?? Dates::today(); $c = ['T' => 0, 'R' => 0, 'ABS' => 0, 'solde' => $rel];
        if (!$u['configure']) return $c;
        $deb = max($u['depuis'], Dates::addDays($fin, -3650)); if ($deb > $fin) return $c;
        $n = Dates::diffDays($deb, $fin) + 1; $mj = self::modifsJours($u['id'], $deb, $fin);
        $cg = Store::pdo()->prepare('SELECT DATE_FORMAT(du, "%Y-%m-%d") AS du, DATE_FORMAT(au, "%Y-%m-%d") AS au FROM `solo_conges` WHERE solo_id = ? AND du <= ? AND au >= ?'); $cg->execute([$u['id'], $fin, $deb]); $conges = $cg->fetchAll();
        for ($i = 0; $i < $n; $i++) {
            $d = Dates::addDays($deb, $i); $x = $mj[$d] ?? self::statutLe($u, $d);
            foreach ($conges as $g) if ($d >= $g['du'] && $d <= $g['au'] && $x !== 'ABS') { $x = 'R'; break; }
            $c[$x]++;
        }
        $c['solde'] = $rel + $c['T'] - $c['R']; return $c;
    }
    /** Solde (T − CR) : reliquat de départ + jours travaillés − jours de repos ou de congé (les absences ne comptent pas). */
    public static function solde(array $u, ?string $jusqua = null): int { return self::cumul($u, $jusqua)['solde']; }
    public static function calendrier(array $u, $mois): array {
        if (!Dates::isMonthKey($mois)) throw httpErr('Mois invalide');
        $debut = $mois . '-01'; $fin = Dates::monthEnd($mois); $pdo = Store::pdo();
        $feries = []; $ferieType = []; foreach (Holidays::between($debut, $fin, '') as $h) { $feries[$h['date']][] = $h['nom']; $ferieType[$h['date']] = ($ferieType[$h['date']] ?? '') === 'religieuse' ? 'religieuse' : $h['type']; }
        $ram = Holidays::ramadan($debut, $fin);
        $ov = $pdo->prepare('SELECT DATE_FORMAT(jour, "%Y-%m-%d") AS jour, statut FROM `solo_jours` WHERE solo_id = ? AND jour BETWEEN ? AND ?'); $ov->execute([$u['id'], $debut, $fin]); $modifs = []; foreach ($ov->fetchAll() as $o) $modifs[$o['jour']] = $o['statut'];
        $ev = $pdo->prepare('SELECT id, DATE_FORMAT(jour, "%Y-%m-%d") AS jour, libelle, type, annuel FROM `solo_evenements` WHERE solo_id = ? AND ((annuel = "0" AND jour BETWEEN ? AND ?) OR (annuel = "1" AND MONTH(jour) = ?))');
        $ev->execute([$u['id'], $debut, $fin, (int)substr($mois, 5, 2)]);
        $evs = []; foreach ($ev->fetchAll() as $e) { $j = $e['annuel'] === '1' ? $mois . '-' . substr($e['jour'], 8, 2) : $e['jour']; if ($j < $debut || $j > $fin) continue; $evs[$j][] = ['id' => $e['id'], 'libelle' => $e['libelle'], 'type' => $e['type'], 'annuel' => $e['annuel'] === '1']; }
        $cg = $pdo->prepare('SELECT id, DATE_FORMAT(du, "%Y-%m-%d") AS du, DATE_FORMAT(au, "%Y-%m-%d") AS au, libelle FROM `solo_conges` WHERE solo_id = ? AND du <= ? AND au >= ?');
        $cg->execute([$u['id'], $fin, $debut]); $conges = $cg->fetchAll();
        if (!empty($u['naissance'])) {   // la date de naissance donne un anniversaire chaque année, sans doublon avec les événements saisis
            $mj = substr($u['naissance'], 5, 5); $an = (int)substr($mois, 0, 4); if ($mj === '02-29' && !checkdate(2, 29, $an)) $mj = '02-28';
            if (substr($mj, 0, 2) === substr($mois, 5, 2)) $evs[$mois . '-' . substr($mj, 3, 2)][] = ['id' => '', 'libelle' => 'Mon anniversaire', 'type' => 'anniversaire', 'annuel' => true, 'auto' => true];
        }
        $jours = []; $n = Dates::daysInMonth((int)substr($mois, 0, 4), (int)substr($mois, 5, 2));
        for ($i = 1; $i <= $n; $i++) {
            $d = $mois . '-' . Dates::pad($i); $prevu = $u['configure'] ? self::statutLe($u, $d) : ''; $st = $prevu !== '' && isset($modifs[$d]) ? $modifs[$d] : $prevu;
            $enRamadan = false; foreach ($ram as $r) if ($d >= $r[0] && $d <= $r[1]) $enRamadan = true;
            $conge = false; foreach ($conges as $c) if ($d >= $c['du'] && $d <= $c['au']) $conge = true;
            $e = $evs[$d] ?? [];
            foreach ($e as &$x) $x['presence'] = $conge ? 'conge' : ($st === 'T' ? 'travail' : ($st === 'R' ? 'maison' : ''));
            unset($x);
            $jours[] = ['date' => $d, 'statut' => $st, 'prevu' => $prevu, 'modifie' => isset($modifs[$d]) && $prevu !== '', 'conge' => $conge, 'ferie' => $feries[$d] ?? [], 'ferie_type' => $ferieType[$d] ?? '', 'ramadan' => $enRamadan, 'evenements' => $e];
        }
        return ['mois' => $mois, 'jours' => $jours, 'compteur' => self::compteur($u, Dates::today()), 'solde' => self::solde($u), 'cumul' => self::cumul($u, min(Dates::monthEnd($mois), Dates::today())), 'rotation' => $u['rotation'], 'depuis' => $u['depuis'], 'statut' => $u['statut']];
    }

    /** Modifie le pointage de quelques jours (T travail, R repos, ABS absence) ; '' rétablit la rotation prévue. Au plus 366 jours à la fois. */
    public static function jourEnregistrer(array $u, $d): array {
        self::schema(); $d = is_array($d) ? $d : [];
        $du = (string)($d['du'] ?? ''); $au = (string)($d['au'] ?? $du); $st = strtoupper(trim((string)($d['statut'] ?? '')));
        if (!Dates::isDate($du) || !Dates::isDate($au) || $au < $du) throw httpErr('Dates invalides');
        if (Dates::diffDays($du, $au) > 365) throw httpErr('Période trop longue (366 jours au plus)');
        if (!in_array($st, ['', 'T', 'R', 'ABS'], true)) throw httpErr('Statut inconnu');
        if (!$u['configure']) throw httpErr("Réglez d'abord votre rotation");
        $pdo = Store::pdo(); $n = 0;
        for ($j = $du; $j <= $au; $j = Dates::addDays($j, 1)) {
            if ($st === '' || $st === self::statutLe($u, $j)) $pdo->prepare('DELETE FROM `solo_jours` WHERE solo_id = ? AND jour = ?')->execute([$u['id'], $j]); // identique au prévu : rien à retenir
            else $pdo->prepare('REPLACE INTO `solo_jours` (solo_id, jour, statut) VALUES (?,?,?)')->execute([$u['id'], $j, $st]);
            $n++;
        }
        return ['jours' => $n];
    }

    // ----- simulation et modification du planning (moteur « Simulation » de l'interface) -----
    /** Données de la simulation : planning réel (370 jours à partir de J−40), rotation normale (sans décalage), réglages, derniers décalages. */
    public static function simulation(array $u): array {
        self::schema(); if (!$u['configure']) throw httpErr("Réglez d'abord votre rotation");
        $auj = Dates::today(); $F = Dates::addDays($auj, -40); $n = 370;
        [$jt, $jr] = array_map('intval', explode('/', $u['rotation']));
        // rotation « normale » : celle qui est en vigueur aujourd'hui, prolongée avant et après, sans aucun jour modifié
        $dep = $u['depuis']; $st = $u['statut']; foreach (self::segments($u['id']) as $sg) if ($sg['depuis'] <= $auj) { $dep = $sg['depuis']; $st = $sg['statut']; }
        $copie = ['id' => '', 'depuis' => $dep, 'statut' => $st, 'rotation' => $u['rotation'], 'configure' => true]; $norm = '';
        for ($i = 0; $i < $n; $i++) $norm .= self::statutLe($copie, Dates::addDays($F, $i));
        $m = Store::pdo()->prepare('SELECT numero, DATE_FORMAT(cree_le, "%Y-%m-%d") AS date, DATE_FORMAT(debut, "%Y-%m-%d") AS debut, DATE_FORMAT(reprise_le, "%Y-%m-%d") AS reprise_le, periodes, motif, statut FROM `solo_modifs` WHERE solo_id = ? ORDER BY numero DESC LIMIT 10'); $m->execute([$u['id']]);
        $modifs = array_map(fn($r) => ['periodes' => json_decode($r['periodes'], true)] + $r, $m->fetchAll());
        return ['debut' => $F, 'aujourdhui' => $auj, 'grille' => self::lettres($u, $F, $n), 'grille_normale' => $norm, 'nom' => $u['nom'], 'entreprise' => (string)($u['entreprise'] ?? ''), 'departement' => (string)($u['departement'] ?? ''),
            'rotation' => ['statut' => $u['statut'], 'depuis' => $u['depuis'], 'jours_travail' => $jt, 'jours_repos' => $jr, 'reliquat' => (int)($u['reliquat_depart'] ?? 0)],
            'solde' => self::solde($u), 'feries' => Holidays::between($F, Dates::addDays($F, $n), ''), 'ramadan' => Holidays::ramadan($F, Dates::addDays($F, $n)), 'modifs' => $modifs];
    }
    /** Enregistre un décalage : jours de `debut` à la veille de la reprise fixés en T / R, puis la rotation habituelle repart par `reprise`. Les anciens décalages et jours modifiés à partir de `debut` sont remplacés (on peut annuler la dernière modification). */
    public static function simulationAppliquer(array $u, $d): array {
        self::schema(); $d = is_array($d) ? $d : []; if (!empty($u['demo'])) throw httpErr('Indisponible dans la démonstration', 'DEMO');
        if (!$u['configure']) throw httpErr("Réglez d'abord votre rotation");
        $debut = (string)($d['debut'] ?? ''); $ps = $d['periodes'] ?? []; $rep = (string)($d['reprise'] ?? ''); $auj = Dates::today();
        if (!Dates::isDate($debut)) throw httpErr('Date de début invalide');
        if ($debut < $u['depuis']) throw httpErr('La modification ne peut pas commencer avant le début de la rotation (' . $u['depuis'] . ')');
        if ($debut < Dates::addDays($auj, -30)) throw httpErr('La modification ne peut pas commencer plus de 30 jours dans le passé');
        if ($debut > Dates::addDays($auj, 400)) throw httpErr('La modification est trop lointaine (400 jours maximum)');
        if (!is_array($ps) || !$ps || count($ps) > 12) throw httpErr('De 1 à 12 périodes');
        $tot = 0; $liste = [];
        foreach ($ps as $i => $p) {
            $t = (string)($p['type'] ?? ''); $j = $p['jours'] ?? null;
            if ($t !== 'T' && $t !== 'R') throw httpErr('Période ' . ($i + 1) . ' : indiquez travail ou repos');
            if (!is_int($j) || $j < 1 || $j > 120) throw httpErr('Période ' . ($i + 1) . ' : de 1 à 120 jours');
            $tot += $j; $liste[] = ['type' => $t, 'jours' => $j];
        }
        if ($tot > 400) throw httpErr('Durée totale trop longue (400 jours maximum)');
        if (($rep !== 'T' && $rep !== 'R') || $rep === $liste[count($liste) - 1]['type']) throw httpErr("La rotation habituelle doit reprendre par l'autre statut que la dernière période");
        $pdo = Store::pdo(); $reprise = Dates::addDays($debut, $tot);
        // instantané de ce qui sera remplacé (pour pouvoir annuler)
        $seg = $pdo->prepare('SELECT DATE_FORMAT(depuis, "%Y-%m-%d") AS depuis, statut FROM `solo_segments` WHERE solo_id = ? AND depuis >= ?'); $seg->execute([$u['id'], $debut]);
        $jrs = $pdo->prepare('SELECT DATE_FORMAT(jour, "%Y-%m-%d") AS jour, statut FROM `solo_jours` WHERE solo_id = ? AND jour >= ?'); $jrs->execute([$u['id'], $debut]);
        $avant = json_encode(['segments' => $seg->fetchAll(), 'jours' => $jrs->fetchAll()]);
        $pdo->prepare('DELETE FROM `solo_segments` WHERE solo_id = ? AND depuis >= ?')->execute([$u['id'], $debut]);
        $pdo->prepare('DELETE FROM `solo_jours` WHERE solo_id = ? AND jour >= ?')->execute([$u['id'], $debut]); self::$segCache = [];
        $d1 = $debut;
        foreach ($liste as $p) for ($k = 0; $k < $p['jours']; $k++) { if (self::statutLe($u, $d1) !== $p['type']) $pdo->prepare('REPLACE INTO `solo_jours` (solo_id, jour, statut) VALUES (?,?,?)')->execute([$u['id'], $d1, $p['type']]); $d1 = Dates::addDays($d1, 1); }
        $pdo->prepare('REPLACE INTO `solo_segments` (solo_id, depuis, statut) VALUES (?,?,?)')->execute([$u['id'], $reprise, $rep]); self::$segCache = [];
        $num = 1 + (int)$pdo->query("SELECT COALESCE(MAX(numero), 0) FROM `solo_modifs` WHERE solo_id = '" . $u['id'] . "'")->fetchColumn();
        $pdo->prepare('INSERT INTO `solo_modifs` (solo_id, numero, cree_le, debut, reprise_le, reprise, periodes, motif, avant) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$u['id'], $num, self::maintenant(), $debut, $reprise, $rep, json_encode($liste), self::nettoyer($d['motif'] ?? '', 120), $avant]);
        return ['numero' => $num, 'reprise_le' => $reprise];
    }
    /** Annule la DERNIÈRE modification appliquée (planning d'avant rétabli). */
    public static function simulationAnnuler(array $u): array {
        self::schema(); if (!empty($u['demo'])) throw httpErr('Indisponible dans la démonstration', 'DEMO'); $pdo = Store::pdo();
        $st = $pdo->prepare('SELECT * FROM `solo_modifs` WHERE solo_id = ? AND statut = "appliquee" ORDER BY numero DESC LIMIT 1'); $st->execute([$u['id']]); $m = $st->fetch();
        if (!$m) throw httpErr('Aucune modification à annuler');
        $debut = substr((string)$m['debut'], 0, 10); $avant = json_decode((string)$m['avant'], true) ?: ['segments' => [], 'jours' => []];
        $pdo->prepare('DELETE FROM `solo_segments` WHERE solo_id = ? AND depuis >= ?')->execute([$u['id'], $debut]); $pdo->prepare('DELETE FROM `solo_jours` WHERE solo_id = ? AND jour >= ?')->execute([$u['id'], $debut]);
        foreach ($avant['segments'] as $x) $pdo->prepare('REPLACE INTO `solo_segments` (solo_id, depuis, statut) VALUES (?,?,?)')->execute([$u['id'], $x['depuis'], $x['statut']]);
        foreach ($avant['jours'] as $x) $pdo->prepare('REPLACE INTO `solo_jours` (solo_id, jour, statut) VALUES (?,?,?)')->execute([$u['id'], $x['jour'], $x['statut']]);
        $pdo->prepare('UPDATE `solo_modifs` SET statut = "annulee" WHERE id = ?')->execute([$m['id']]); self::$segCache = [];
        return ['annulee' => (int)$m['numero']];
    }

    // ----- événements et congés -----
    private static function possede(string $table, string $id, string $soloId): bool { $st = Store::pdo()->prepare('SELECT 1 FROM `' . $table . '` WHERE id = ? AND solo_id = ?'); $st->execute([$id, $soloId]); return (bool)$st->fetchColumn(); }
    private static function compter(string $table, string $soloId): int { $st = Store::pdo()->prepare('SELECT COUNT(*) FROM `' . $table . '` WHERE solo_id = ?'); $st->execute([$soloId]); return (int)$st->fetchColumn(); }
    public static function agenda(array $u): array {
        $pdo = Store::pdo();
        $e = $pdo->prepare('SELECT id, DATE_FORMAT(jour, "%Y-%m-%d") AS jour, libelle, type, annuel FROM `solo_evenements` WHERE solo_id = ? ORDER BY jour'); $e->execute([$u['id']]);
        $c = $pdo->prepare('SELECT id, DATE_FORMAT(du, "%Y-%m-%d") AS du, DATE_FORMAT(au, "%Y-%m-%d") AS au, libelle FROM `solo_conges` WHERE solo_id = ? ORDER BY du'); $c->execute([$u['id']]);
        return ['evenements' => $e->fetchAll(), 'conges' => $c->fetchAll()];
    }
    public static function evenementEnregistrer(array $u, $d): array {
        $d = is_array($d) ? $d : []; $pdo = Store::pdo();
        $jour = (string)($d['jour'] ?? ''); $lib = self::nettoyer($d['libelle'] ?? '', 80); $type = (string)($d['type'] ?? 'autre');
        if (!Dates::isDate($jour) || $jour < '1900-01-01' || $jour > '2100-12-31') throw httpErr('Date invalide');
        if (mb_strlen($lib) < 1) throw httpErr('Indiquez un intitulé');
        if (!in_array($type, ['anniversaire', 'fete', 'autre'], true)) $type = 'autre';
        $annuel = !empty($d['annuel']) && $d['annuel'] !== '0' ? '1' : '0';
        $id = (string)($d['id'] ?? '');
        if ($id !== '') {
            if (!self::possede('solo_evenements', $id, $u['id'])) throw httpErr('Événement introuvable');
            $pdo->prepare('UPDATE `solo_evenements` SET jour = ?, libelle = ?, type = ?, annuel = ? WHERE id = ? AND solo_id = ?')->execute([$jour, $lib, $type, $annuel, $id, $u['id']]);
        } else {
            if (self::compter('solo_evenements', $u['id']) >= self::MAX_EVENEMENTS) throw httpErr('Limite atteinte : ' . self::MAX_EVENEMENTS . ' événements au plus');
            $id = bin2hex(random_bytes(8));
            $pdo->prepare('INSERT INTO `solo_evenements` (id, solo_id, jour, libelle, type, annuel) VALUES (?,?,?,?,?,?)')->execute([$id, $u['id'], $jour, $lib, $type, $annuel]);
        }
        return ['id' => $id, 'jour' => $jour, 'libelle' => $lib, 'type' => $type, 'annuel' => $annuel === '1'];
    }
    public static function evenementSupprimer(array $u, $id): bool { Store::pdo()->prepare('DELETE FROM `solo_evenements` WHERE id = ? AND solo_id = ?')->execute([(string)$id, $u['id']]); return true; }
    public static function congeEnregistrer(array $u, $d): array {
        $d = is_array($d) ? $d : []; $pdo = Store::pdo();
        $du = (string)($d['du'] ?? ''); $au = (string)($d['au'] ?? ''); $lib = self::nettoyer($d['libelle'] ?? '', 80);
        if (!Dates::isDate($du) || !Dates::isDate($au) || $du < '2000-01-01' || $au > '2100-12-31') throw httpErr('Dates invalides');
        if ($au < $du) throw httpErr('La fin du congé précède son début');
        if (Dates::diffDays($du, $au) + 1 > self::MAX_JOURS_CONGE) throw httpErr('Un congé dure ' . self::MAX_JOURS_CONGE . ' jours au plus');
        $id = (string)($d['id'] ?? '');
        if ($id !== '') {
            if (!self::possede('solo_conges', $id, $u['id'])) throw httpErr('Congé introuvable');
            $pdo->prepare('UPDATE `solo_conges` SET du = ?, au = ?, libelle = ? WHERE id = ? AND solo_id = ?')->execute([$du, $au, $lib, $id, $u['id']]);
        } else {
            if (self::compter('solo_conges', $u['id']) >= self::MAX_CONGES) throw httpErr('Limite atteinte : ' . self::MAX_CONGES . ' congés au plus');
            $id = bin2hex(random_bytes(8));
            $pdo->prepare('INSERT INTO `solo_conges` (id, solo_id, du, au, libelle) VALUES (?,?,?,?,?)')->execute([$id, $u['id'], $du, $au, $lib]);
        }
        return ['id' => $id, 'du' => $du, 'au' => $au, 'libelle' => $lib];
    }
    public static function congeSupprimer(array $u, $id): bool { Store::pdo()->prepare('DELETE FROM `solo_conges` WHERE id = ? AND solo_id = ?')->execute([(string)$id, $u['id']]); return true; }

    // ----- export et suppression -----
    public static function exporter(array $u): array {
        return ['application' => 'sijil-solo', 'date' => gmdate('Y-m-d\TH:i:s\Z'), 'profil' => ['email' => $u['email'], 'nom' => $u['nom'], 'naissance' => (string)($u['naissance'] ?? ''), 'entreprise' => (string)($u['entreprise'] ?? ''), 'departement' => (string)($u['departement'] ?? ''), 'reliquat_depart' => (int)($u['reliquat_depart'] ?? 0), 'nom_famille' => (string)($u['nom_famille'] ?? ''), 'matricule' => (string)($u['matricule'] ?? ''), 'fonction' => (string)($u['fonction'] ?? ''), 'ville' => (string)($u['ville'] ?? ''), 'entete' => (string)($u['entete'] ?? ''), 'photo' => (string)($u['photo'] ?? ''), 'rotation' => $u['rotation'], 'depuis' => $u['depuis'], 'statut' => $u['statut'], 'langue' => $u['langue']]] + self::agenda($u);
    }
    /** Suppression définitive du compte et de toutes ses données, sur demande de la personne (elle retape « SUPPRIMER »). */
    public static function supprimer(array $u, $confirme): array {
        if (trim((string)$confirme) !== 'SUPPRIMER') throw httpErr('Confirmation incorrecte : tapez SUPPRIMER');
        self::supprimerCompte($u['id']);
        return ['supprime' => true];
    }
    public static function supprimerCompte(string $id): void {
        $pdo = Store::pdo();
        foreach (['solo_evenements', 'solo_conges', 'solo_jours', 'solo_segments', 'solo_modifs'] as $t) $pdo->prepare('DELETE FROM `' . $t . '` WHERE solo_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM `solos` WHERE id = ?')->execute([$id]);
    }

    // ----- comptes dormants -----
    /** Une fois par jour (appelée par la tâche planifiée) : avertit UNE fois par e-mail les comptes sans connexion depuis `solo_dormant_jours` − 30 jours (365 par défaut), puis supprime
     *  ceux qui ne se sont pas reconnectés dans les 30 jours qui suivent l'avertissement. Jamais plus de 50 e-mails par passage (pas d'envoi en masse). */
    public static function maintenance(?int $now = null): array {
        $now = $now ?? time(); self::schema(); $pdo = Store::pdo();
        $dormant = max(60, (int)conf('solo_dormant_jours', 365)); $delai = 30;
        $date = fn(int $t) => gmdate('Y-m-d H:i:s', $t);
        $supprimes = 0; $avertis = 0;
        $st = $pdo->prepare('SELECT id FROM `solos` WHERE avert_le IS NOT NULL AND avert_le <= ? AND derniere_connexion <= avert_le AND email <> ? LIMIT 500');
        $st->execute([$date($now - $delai * 86400), self::DEMO_EMAIL]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) { self::supprimerCompte((string)$id); $supprimes++; }
        $st = $pdo->prepare('SELECT id, email FROM `solos` WHERE avert_le IS NULL AND derniere_connexion < ? AND email <> ? ORDER BY derniere_connexion LIMIT 50');
        $st->execute([$date($now - ($dormant - $delai) * 86400), self::DEMO_EMAIL]);
        foreach ($st->fetchAll() as $s) {
            try {
                $lien = rtrim(Mail::shell(), '/') . '/';
                Mail::send(['to' => $s['email'], 'subject' => 'Sijil Solo — votre compte sera supprimé / Your account will be deleted / سيُحذف حسابك', 'cta' => ['label' => 'Garder mon compte', 'url' => $lien],
                    'body' => "Bonjour,\n\nVous ne vous êtes pas connecté à Sijil Solo depuis longtemps. Sans connexion dans les $delai prochains jours, votre compte et ses données (rotation, congés, événements) seront supprimés.\nPour le garder, il suffit de vous reconnecter :\n$lien\n\n---\nHello,\n\nYou have not signed in to Sijil Solo for a long time. Without a sign-in in the next $delai days, your account and its data (rotation, leave, events) will be deleted.\nTo keep it, just sign in again:\n$lien\n\n---\nمرحبًا،\n\nلم تسجّل الدخول إلى Sijil Solo منذ مدة طويلة. إذا لم تسجّل الدخول خلال $delai يومًا القادمة فسيُحذف حسابك وبياناته (المناوبة والإجازات والأحداث).\nللاحتفاظ به يكفي أن تسجّل الدخول من جديد:\n$lien"]);
                $pdo->prepare('UPDATE `solos` SET avert_le = ? WHERE id = ?')->execute([$date($now), $s['id']]); $avertis++;
            } catch (Throwable $e) { error_log('Avertissement solo non envoyé : ' . $e->getMessage()); } // pas d'avertissement = pas de suppression
        }
        return ['avertis' => $avertis, 'supprimes' => $supprimes];
    }

    // ----- sauvegarde, restauration et chiffres pour la console -----
    const TABLES_SAUVEGARDE = ['solos', 'solo_evenements', 'solo_conges', 'solo_jours', 'solo_segments', 'solo_modifs'];
    const TABLES_ANCIENNES = ['solos', 'solo_evenements', 'solo_conges']; // une sauvegarde faite avant « solo_jours » reste restaurable
    public static function exporterTout(): array {
        self::schema(); $pdo = Store::pdo(); $out = [];
        foreach (self::TABLES_SAUVEGARDE as $t) $out[$t] = $pdo->query('SELECT * FROM `' . $t . '`')->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    }
    /** Remplace tous les comptes solo par ceux d'une sauvegarde (appelée après la sauvegarde « avant restauration »). Renvoie le nombre de tables rétablies. */
    public static function importerTout($d): int {
        self::schema(); $pdo = Store::pdo(); $d = is_array($d) ? $d : [];
        foreach (self::TABLES_ANCIENNES as $t) if (!isset($d[$t]) || !is_array($d[$t])) throw httpErr('Contenu de la sauvegarde solo incomplet : restauration refusée', 'ALTEREE');
        $n = 0;
        Store::withLock(function () use ($pdo, $d, &$n) {
            foreach (self::TABLES_SAUVEGARDE as $t) {
                $pdo->exec('DELETE FROM `' . $t . '`');
                foreach (($d[$t] ?? []) as $r) {
                    if (!is_array($r) || !$r) continue;
                    $cols = array_keys($r); foreach ($cols as $c) if (!preg_match('/^[a-z_]+$/', (string)$c)) throw httpErr('Contenu de la sauvegarde solo invalide : restauration refusée', 'ALTEREE');
                    $pdo->prepare('INSERT INTO `' . $t . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($r));
                }
                $n++;
            }
        });
        return $n;
    }
    /** Chiffres pour la console JawlaDev : jamais un compte ni une adresse. */
    public static function compteurs(): array {
        self::schema(); $pdo = Store::pdo();
        return ['comptes' => (int)$pdo->query('SELECT COUNT(*) FROM `solos` WHERE email <> "' . self::DEMO_EMAIL . '"')->fetchColumn(),
            'actifs_30_jours' => (int)$pdo->query("SELECT COUNT(*) FROM `solos` WHERE email <> '" . self::DEMO_EMAIL . "' AND derniere_connexion >= '" . gmdate('Y-m-d H:i:s', time() - 30 * 86400) . "'")->fetchColumn(),
            'plafond' => (int)conf('solo_max', 5000)];
    }
}
