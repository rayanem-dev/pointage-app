<?php
/** Agents : le responsable d’équipe ET l'admin peuvent créer des agents ; seul l'admin gère rôles, groupes et accès au Setup. */
final class Agents {
    public static function list(): array { return Store::readTable('Agents'); }
    public static function get($id): ?array { foreach (self::list() as $a) if ($a['id'] === $id) return $a; return null; }
    public static function publicAgent(array $a): array { unset($a['password_hash'], $a['salt']); return $a; }
    private static function activeAdmins(array $all): int { return count(array_filter($all, fn($x) => $x['role'] === 'admin' && $x['actif'] === '1')); }
    private static function randomPassword(): string { return substr(uuid(), 0, 10); }
    /** Ni administrateur, ni compte de consultation, ni personnel administratif du prestataire (non pointé). */
    public static function isPerson(array $a): bool { return $a['role'] !== 'admin' && $a['role'] !== 'client' && $a['origine'] === ''; }
    /** Périmètre d'un responsable : « tous », « contrat » (agents de son contrat + rattachés), « rattaches », « libres » (sans contrat ni agent rattaché : les agents sans responsable). */
    private static function dateOuVide($v): string { $s = trim((string)($v ?? '')); return Dates::isDate($s) ? $s : ''; }
    /** Début et fin du contrat de l'agent : ses propres dates, sinon celles du contrat de prestation auquel il est affecté. */
    public static function contratDates(?array $a): array {
        $ct = null; if ($a && ($a['contrat'] ?? '') !== '') foreach (Contrats::contrats() as $c) if ($c['numero'] === $a['contrat']) $ct = $c;
        return ['debut' => ($a['contrat_debut'] ?? '') ?: ($ct && Dates::isDate($ct['date_debut']) ? $ct['date_debut'] : ''), 'fin' => ($a['contrat_fin'] ?? '') ?: ($ct ? Contrats::dateFin($ct['date_debut'], $ct['duree_mois']) : '')];
    }
    public static function perimetre(?array $u): string {
        if (!$u || $u['role'] !== 'chef') return '';
        if (($u['portee'] ?? '') === 'tous') return 'tous';
        if (($u['portee'] ?? '') === 'equipe') return 'rattaches';
        if (($u['contrat'] ?? '') !== '') return 'contrat';
        foreach (self::list() as $a) if ($a['chef_id'] === $u['id'] && $a['id'] !== $u['id']) return 'rattaches';
        return 'libres'; // sans contrat ni agent rattaché : les agents qui n'ont pas de responsable
    }
    public static function tous(?array $u): bool { return self::perimetre($u) === 'tous'; }
    public static function suit(?array $u, ?array $a): bool { $m = self::perimetre($u); return $m !== '' && $a !== null && ($m === 'tous' || $a['chef_id'] === $u['id'] || ($m === 'contrat' && $a['contrat'] === $u['contrat']) || ($m === 'libres' && $a['chef_id'] === '')); }
    public static function alpha(array $arr): array { usort($arr, fn($a, $b) => strcmp(Format::norm($a['nom']), Format::norm($b['nom'])) ?: strcmp((string)$a['nom'], (string)$b['nom'])); return $arr; }
    public static function visibleTo(array $user): array { return self::alpha(self::visibleRaw($user)); }
    private static function visibleRaw(array $user): array {
        $all = array_values(array_filter(self::list(), fn($a) => $a['actif'] === '1' && self::isPerson($a)));
        if ($user['role'] === 'admin') return $all;
        if ($user['role'] === 'client') return $user['contrat'] !== '' ? array_values(array_filter($all, fn($a) => $a['contrat'] === $user['contrat'])) : $all;
        if ($user['role'] === 'chef') return array_values(array_filter($all, fn($a) => $a['id'] === $user['id'] || self::suit($user, $a)));
        return array_values(array_filter($all, fn($a) => $a['id'] === $user['id']));
    }
    /** Solde (T − CR) de départ, en jours entiers + ou − (vide = 0). */
    public static function reliquatDepart($v): string {
        $t = trim((string)($v ?? '')); if ($t === '' || $t === '0') return '';
        if (!preg_match('/^[-+−]?\d{1,4}$/u', $t)) throw httpErr('Reliquat de départ : un nombre de jours entier, positif ou négatif');
        return (string)(int)str_replace(['+', '−'], ['', '-'], $t);
    }
    public static function normRotation($v): string {
        $t = preg_replace('/\s/', '', (string)($v ?? ''));
        if ($t === '') return '';
        if (!preg_match('/^(\d{1,3})\/(\d{1,3})$/', $t, $m) || (int)$m[1] < 1 || (int)$m[2] < 1) throw httpErr('Rotation invalide : écrire jours de travail/jours de repos, par exemple 14/14');
        return (int)$m[1] . '/' . (int)$m[2];
    }
    public static function rotationParams(?array $a, array $params): array {
        if ($a && ($a['rotation'] ?? '') !== '' && preg_match('/^(\d+)\/(\d+)$/', $a['rotation'], $t)) { $params['jours_travail'] = $t[1]; $params['jours_repos'] = $t[2]; }
        return $params;
    }
    public static function manageable(array $user, array $a): bool { return $user['role'] === 'admin' || ($user['role'] === 'chef' && self::suit($user, $a) && $a['role'] === 'agent' && $a['origine'] === ''); }
    /** Badges : l'administrateur toujours ; un responsable d'équipe sauf si la case lui a été retirée (vide = accordé par défaut). */
    public static function peutBadges(array $u): bool { return $u['role'] === 'admin' || ($u['role'] === 'chef' && ($u['acces_badges'] ?? '') !== '0'); }
    private static function flag($v): string { return $v === true || $v === '1' || $v === 1 ? '1' : '0'; }

    public static function create(array $user, array $data): array {
        $nom = trim((string)($data['nom'] ?? ''));
        $type = ($data['type'] ?? '') === 'vehicule' ? 'vehicule' : 'personne'; $isVh = $type === 'vehicule';
        $email = $isVh ? '' : mb_strtolower(trim((string)($data['email'] ?? '')));
        if ($nom === '') throw httpErr($isVh ? 'Immatriculation / identifiant du véhicule obligatoire' : 'Nom obligatoire');
        if (!$isVh && !Format::validEmail($email)) throw httpErr('Email invalide');
        $isAdmin = $user['role'] === 'admin';
        $role = $isVh ? 'agent' : ($isAdmin ? (($data['role'] ?? '') ?: 'agent') : 'agent');
        if ($role === 'client' && !$isAdmin) throw httpErr("Réservé à l'administrateur", 'FORBIDDEN');
        if (!in_array($role, CFG()['ROLES'], true)) throw httpErr('Rôle invalide');
        $all = self::list();
        if ($email !== '') foreach ($all as $a) if (mb_strtolower($a['email']) === $email) throw httpErr('Email déjà utilisé');
        $password = $isVh ? '' : (($data['password'] ?? '') ?: self::randomPassword());
        $cred = $isVh ? ['password_hash' => '', 'salt' => ''] : Auth::makeCredentials($password);
        $fonction = Contrats::checkAffectation(['contrat' => trim((string)($data['contrat'] ?? '')), 'fonction' => trim((string)($data['fonction'] ?? '')), 'role' => $role, 'type' => $type, 'origine' => ''], '');
        $agent = [
            'id' => newId('A'), 'nom' => $nom, 'fonction' => $fonction, 'affectation' => trim((string)($data['affectation'] ?? '')),
            'contrat' => trim((string)($data['contrat'] ?? '')), 'email' => $email, 'role' => $role,
            'chef_id' => $isAdmin ? (string)($data['chef_id'] ?? '') : $user['id'], 'actif' => '1',
            'acces_setup' => $isAdmin && $role === 'chef' && !empty($data['acces_setup']) ? '1' : '0', 'acces_exports' => $isAdmin && $role === 'chef' && !empty($data['acces_exports']) ? '1' : '0', 'acces_rh' => $isAdmin && $role === 'chef' && !empty($data['acces_rh']) ? '1' : '0', 'acces_badges' => $isAdmin && $role === 'chef' && !(array_key_exists('acces_badges', $data) && ($data['acces_badges'] === false || $data['acces_badges'] === '0' || $data['acces_badges'] === 0)) ? '1' : '0', 'portee' => $isAdmin && $role === 'chef' && in_array($data['portee'] ?? '', ['tous', 'equipe'], true) ? $data['portee'] : '',
            'password_hash' => $cred['password_hash'], 'salt' => $cred['salt'], 'date_entree' => self::dateOuVide($data['date_entree'] ?? ''), 'reliquat_depart' => self::reliquatDepart($data['reliquat_depart'] ?? ''), 'contrat_debut' => self::dateOuVide($data['contrat_debut'] ?? ''), 'contrat_fin' => self::dateOuVide($data['contrat_fin'] ?? ''), 'type' => $type, 'rotation' => $isVh ? '' : self::normRotation($data['rotation'] ?? ''),
        ];
        Store::writeTable('Agents', array_merge($all, [$agent]));
        return ['agent' => self::publicAgent($agent), 'password' => $password];
    }
    public static function update(array $user, $id, array $data): array {
        $all = self::list(); $a = self::applyUpdate($user, $all, $id, $data);
        Store::writeTable('Agents', $all);
        return self::publicAgent($a);
    }
    public static function updateMany(array $user, $ids, ?array $data): array {
        $ids = array_values(array_unique((array)($ids ?? [])));
        if (!$ids) throw httpErr('Aucun agent sélectionné');
        $allowed = [];
        foreach (['affectation', 'rotation', 'contrat', 'fonction', 'chef_id', 'actif'] as $k) if (isset($data[$k])) $allowed[$k] = $data[$k];
        $role = (in_array($data['role'] ?? '', ['agent', 'chef'], true) && $user['role'] === 'admin') ? $data['role'] : ''; // rôle en lot : Agent ↔ Responsable d'équipe seulement
        if (!$allowed && $role === '') throw httpErr('Rien à modifier : renseignez au moins un champ');
        $all = self::list();
        foreach ($ids as $id) {
            $d = $allowed; foreach ($all as $a) if ($a['id'] === $id && $role !== '' && ($a['type'] ?? '') !== 'vehicule' && in_array($a['role'], ['agent', 'chef'], true)) $d['role'] = $role;
            self::applyUpdate($user, $all, $id, $d);
        }
        Store::writeTable('Agents', $all);
        return ['modifies' => count($ids)];
    }
    private static function applyUpdate(array $user, array &$all, $id, array $data): array {
        $idx = null; foreach ($all as $i => $x) if ($x['id'] === $id) { $idx = $i; break; }
        if ($idx === null) throw httpErr('Agent introuvable');
        $a = &$all[$idx];
        if (!self::manageable($user, $a)) throw httpErr('Vous ne pouvez pas modifier cet agent', 'FORBIDDEN');
        $isAdmin = $user['role'] === 'admin';
        $before = ['contrat' => $a['contrat'], 'fonction' => $a['fonction'], 'actif' => $a['actif']];
        foreach (['nom', 'fonction', 'affectation', 'contrat'] as $k) if (array_key_exists($k, $data) && $data[$k] !== null) $a[$k] = trim((string)$data[$k]);
        foreach (['date_entree', 'contrat_debut', 'contrat_fin'] as $k) if (array_key_exists($k, $data) && $data[$k] !== null) $a[$k] = self::dateOuVide($data[$k]);
        if (($a['contrat_debut'] ?? '') && ($a['contrat_fin'] ?? '') && $a['contrat_fin'] < $a['contrat_debut']) throw httpErr('La fin du contrat précède son début');
        if (isset($data['email']) && $a['type'] !== 'vehicule') {
            $email = mb_strtolower(trim((string)$data['email']));
            if (!Format::validEmail($email)) throw httpErr('Email invalide');
            foreach ($all as $x) if ($x['id'] !== $id && mb_strtolower($x['email']) === $email) throw httpErr('Email déjà utilisé');
            $a['email'] = $email;
        }
        if (array_key_exists('rotation', $data) && $a['type'] !== 'vehicule') $a['rotation'] = self::normRotation($data['rotation']);
        if (array_key_exists('reliquat_depart', $data) && $a['type'] !== 'vehicule' && ($user['role'] === 'admin' || $user['id'] !== $a['id'])) $a['reliquat_depart'] = self::reliquatDepart($data['reliquat_depart']); // l'entreprise fixe le solde de départ, jamais l'agent lui-même
        if (array_key_exists('actif', $data) && $data['actif'] !== null) {
            $actif = self::flag($data['actif']);
            if ($actif === '0' && $a['role'] === 'admin' && self::activeAdmins($all) < 2) throw httpErr('Il faut au moins un administrateur');
            $a['actif'] = $actif;
        }
        if ($isAdmin) {
            if (isset($data['chef_id'])) $a['chef_id'] = (string)$data['chef_id'];
            if (isset($data['role']) && $a['type'] !== 'vehicule') {
                if (!in_array($data['role'], CFG()['ROLES'], true)) throw httpErr('Rôle invalide');
                if ($a['role'] === 'admin' && $data['role'] !== 'admin' && self::activeAdmins($all) < 2) throw httpErr('Il faut au moins un administrateur');
                $a['role'] = $data['role'];
            }
            if (isset($data['portee']) && ($a['origine'] ?? '') === '') $a['portee'] = in_array($data['portee'], ['tous', 'equipe'], true) ? $data['portee'] : '';
            if (isset($data['acces_setup'])) $a['acces_setup'] = self::flag($data['acces_setup']);
            if (isset($data['acces_exports'])) $a['acces_exports'] = self::flag($data['acces_exports']);
            if (isset($data['acces_rh'])) $a['acces_rh'] = self::flag($data['acces_rh']);
            if (isset($data['acces_badges'])) $a['acces_badges'] = self::flag($data['acces_badges']);
            if ($a['role'] !== 'chef') { $a['acces_setup'] = '0'; $a['acces_exports'] = '0'; $a['acces_rh'] = '0'; $a['acces_badges'] = '0'; if (($a['origine'] ?? '') === '') $a['portee'] = ''; }
        }
        if ($a['role'] !== 'admin' && $a['actif'] === '1' && ($a['contrat'] !== $before['contrat'] || $a['fonction'] !== $before['fonction'] || $before['actif'] !== '1')) $a['fonction'] = Contrats::checkAffectation($a, $a['id'], $all);
        $copy = $a; unset($a);
        return $copy;
    }
    /** Suppression définitive d'un compte (administrateur) : le compte doit être désactivé d'abord ; ses données personnelles sont effacées avec lui. */
    public static function supprimer(array $user, $id, $confirm): array {
        if ($user['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        if ($confirm !== 'SUPPRIMER') throw httpErr('Confirmation incorrecte : tapez SUPPRIMER');
        $all = self::list(); $cible = null; foreach ($all as $x) if ($x['id'] === $id) $cible = $x;
        if (!$cible) throw httpErr('Agent introuvable');
        if ($id === $user['id']) throw httpErr('Vous ne pouvez pas supprimer votre propre compte');
        if ($cible['actif'] === '1') throw httpErr("Désactivez d'abord ce compte, puis supprimez-le");
        if ($cible['role'] === 'admin' && self::activeAdmins($all) < 1) throw httpErr('Il faut au moins un administrateur');
        foreach (Store::readTable('Documents') as $d) if ($d['agent_id'] === $id) Files::delete($d['file_id']);
        foreach (Store::readTable('Depots') as $d) if ($d['agent_id'] === $id) Files::delete($d['file_id']);
        foreach (Store::readTable('DossierAdmin') as $d) if ($d['agent_id'] === $id) Files::delete($d['file_id']);
        foreach (['Documents', 'Depots', 'DossierAdmin', 'FichesRH', 'Demandes', 'Remarques'] as $n) Store::writeTable($n, array_values(array_filter(Store::readTable($n), fn($r) => ($r['agent_id'] ?? '') !== $id)));
        Store::pdo()->prepare('DELETE FROM ' . Store::t('pointage') . ' WHERE agent_id=?')->execute([$id]);
        Auth::revokeAll('', $id);
        $reste = []; foreach ($all as $x) { if ($x['id'] === $id) continue; if ($x['chef_id'] === $id) $x['chef_id'] = ''; $reste[] = $x; }
        Store::writeTable('Agents', $reste);
        return ['supprime' => $cible['nom']];
    }
    public static function setPassword(array $user, $id, string $password): void {
        $all = self::list(); $idx = null; foreach ($all as $i => $x) if ($x['id'] === $id) { $idx = $i; break; }
        if ($idx === null) throw httpErr('Agent introuvable');
        if ($id !== $user['id'] && !self::manageable($user, $all[$idx])) throw httpErr('Accès refusé', 'FORBIDDEN');
        $cred = Auth::makeCredentials($password);
        $all[$idx]['password_hash'] = $cred['password_hash']; $all[$idx]['salt'] = $cred['salt'];
        Store::writeTable('Agents', $all);
        Auth::revokeAll('', $id);
    }
    public static function sendAccess(array $user, $id, $password): array {
        $a = self::get($id);
        if (!$a) throw httpErr('Agent introuvable');
        if (!self::manageable($user, $a)) throw httpErr('Accès refusé', 'FORBIDDEN');
        if ($a['type'] === 'vehicule' || !Format::validEmail($a['email'] ?? '')) throw httpErr("Cet agent n'a pas d'adresse e-mail");
        if ($a['actif'] !== '1') throw httpErr("Compte désactivé : réactivez-le avant d'envoyer les accès");
        $pw = (string)($password ?? ''); $reuse = $pw !== '' && Auth::check($a, $pw);
        if (!$reuse) { $pw = self::randomPassword(); self::setPassword($user, $id, $pw); }
        $societe = Params::get()['prestataire_nom'] ?: 'Sijil';
        $body = 'Bonjour ' . $a['nom'] . ",\n\nVotre accès à Sijil (" . $societe . ") :\nLien : " . Mail::lien() . (Tenants::codeActuel() !== '' ? "\nCode entreprise : " . Tenants::codeActuel() : '') . "\nIdentifiant : " . $a['email'] . "\nMot de passe provisoire : " . $pw . "\n(à changer à la première connexion)\n\nCordialement,\n" . $user['nom'];
        Mail::send(['to' => $a['email'], 'replyTo' => $user['email'] ?: null, 'subject' => 'Votre accès Sijil — ' . $societe, 'body' => $body, 'societe' => $societe, 'cta' => ['label' => 'Ouvrir Sijil', 'url' => Mail::lien()]]);
        return ['envoye' => true, 'to' => $a['email'], 'nouveau' => !$reuse, 'password' => $reuse ? '' : $pw];
    }
    public static function sendAccessByEmail(array $user, $email): array {
        if ($user['role'] !== 'admin') throw httpErr('Accès refusé', 'FORBIDDEN');
        $e = strtolower(trim((string)$email)); $a = null;
        foreach (self::list() as $x) if (strtolower((string)$x['email']) === $e) $a = $x;
        if (!$a) throw httpErr("Aucun compte pour cette adresse : enregistrez d'abord la page (le compte est créé à l'enregistrement)");
        return self::sendAccess($user, $a['id'], '');
    }
    public static function changeOwnPassword(array $user, $current, $next): void {
        if (!Auth::check($user, $current)) throw httpErr('Mot de passe actuel incorrect');
        self::setPassword($user, $user['id'], (string)$next);
    }
    /** Création du premier administrateur (installation). */
    public static function ensureAdmin($email, $password, $nom = ''): ?array {
        $all = self::list();
        foreach ($all as $a) if ($a['role'] === 'admin') return null;
        $email = mb_strtolower(trim((string)$email));
        if (!Format::validEmail($email)) throw httpErr("E-mail de l'administrateur invalide");
        $cred = Auth::makeCredentials($password);
        $admin = ['id' => newId('A'), 'nom' => $nom ?: 'Administrateur', 'fonction' => '', 'affectation' => '', 'contrat' => '', 'email' => $email, 'role' => 'admin', 'chef_id' => '', 'actif' => '1', 'acces_setup' => '1', 'password_hash' => $cred['password_hash'], 'salt' => $cred['salt'], 'date_entree' => ''];
        Store::writeTable('Agents', array_merge($all, [$admin]));
        return self::publicAgent($admin);
    }
}
