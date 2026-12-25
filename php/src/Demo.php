<?php
/**
 * Entreprise de démonstration « DEMO » : une société fictive que les visiteurs essaient avant de demander un essai (identifiant demo, mot de passe demo).
 * Miroir de appscript/Demo.gs. Quatre comptes, un par profil : demo (administrateur), demo-chef (responsable d'équipe), demo-agent (agent), demo-client (client en consultation).
 * Tout est fictif et remis à zéro chaque nuit (cron.php) ou à la demande de l'éditeur (menu Clients → « Démonstration »).
 * Sécurité : aucun e-mail réel n'est envoyé depuis la démonstration, le mot de passe des comptes ne se change pas, le vidage et la restauration sont désactivés,
 * les fichiers déposés sont limités en taille et en nombre, et plus rien ne subsiste après la remise à zéro.
 */
final class Demo {
    const CODE = 'DEMO';
    const DOMAIN = '@demo.sijil';
    const PASSWORD = 'demo';
    const SOCIETE = 'SARL HORIZON SERVICES (démo)';
    const CONTRAT = 'I/24/DEMO-SRV/2025';
    const PROFILS = [
        'demo' => ['role' => 'admin', 'label' => 'Administrateur'],
        'demo-chef' => ['role' => 'chef', 'label' => "Responsable d'équipe"],
        'demo-agent' => ['role' => 'agent', 'label' => 'Agent'],
        'demo-client' => ['role' => 'client', 'label' => 'Client'],
    ];
    const BLOQUE = ['passwordOwn', 'agentPassword', 'vider', 'backupRestore', 'backupCreate', 'backupImport', 'profilPhotoSave', 'badgesReglagesSave', 'badgesHistorise'];
    const MAX_BYTES = 2 * 1024 * 1024; // 2 Mo par fichier déposé
    const MAX_DEPOTS = 60;             // dépôts par heure, tous visiteurs confondus

    public static function isDemo(): bool { return Tenants::code() === self::CODE; }
    private static function emailOf(string $id): string { return $id . self::DOMAIN; }
    private static function registered(): ?array { $c = Tenants::find(self::CODE); return $c && $c['classeur_id'] !== '' && $c['statut'] !== 'suspendu' ? $c : null; }
    public static function available(): bool { try { return self::registered() !== null; } catch (Throwable $e) { return false; } }
    public static function blocked(string $name): bool { return in_array($name, self::BLOQUE, true); }

    /** « demo » (ou demo-chef…) sans code entreprise : ouvre la démonstration. */
    public static function resolveLogin($identifier, $code): ?array {
        $id = mb_strtolower(trim((string)$identifier));
        if (!isset(self::PROFILS[$id])) return null;
        $c = strtoupper(trim((string)$code));
        if ($c !== '' && $c !== self::CODE) return null;
        if (!self::available()) return null;
        return ['email' => self::emailOf($id), 'code' => self::CODE];
    }
    private static function profilOf(?array $user): string {
        $e = mb_strtolower((string)($user['email'] ?? ''));
        foreach (array_keys(self::PROFILS) as $k) if (self::emailOf($k) === $e) return $k;
        return '';
    }
    public static function info(?array $user): ?array {
        if (!self::isDemo()) return null;
        $profils = []; foreach (self::PROFILS as $k => $p) $profils[] = ['id' => $k, 'label' => $p['label'], 'role' => $p['role']];
        return ['profil' => self::profilOf($user), 'profils' => $profils];
    }
    /** Bascule d'un profil à l'autre sans ressaisir de mot de passe (démonstration seulement). */
    public static function switchTo(string $profil): array {
        if (!self::isDemo()) throw httpErr('Réservé à la démonstration', 'FORBIDDEN');
        if (!isset(self::PROFILS[$profil])) throw httpErr('Profil inconnu');
        $agent = null;
        foreach (Agents::list() as $a) if (mb_strtolower($a['email']) === self::emailOf($profil) && $a['actif'] === '1') { $agent = $a; break; }
        if (!$agent) throw httpErr("Compte de démonstration introuvable : demandez la remise à zéro à l'éditeur");
        return Auth::openSession(self::CODE, $agent);
    }
    /** Limites des dépôts de fichiers dans la démonstration. */
    public static function checkUpload(int $bytes): void {
        if (!self::isDemo()) return;
        if ($bytes > self::MAX_BYTES) throw httpErr('Démonstration : 2 Mo maximum par fichier');
        if (!Format::allow('DEMO_UPLOAD', self::MAX_DEPOTS, 3600)) throw httpErr('Démonstration : trop de dépôts pour le moment, réessayez plus tard');
    }

    // ---------- fabrication des données fictives ----------
    /** PDF minimal et valide (texte ASCII) : document fictif déposé chez un agent. */
    private static function pdfBase64(string $titre): string {
        $content = 'BT /F1 16 Tf 40 130 Td (' . $titre . ') Tj 0 -28 Td /F1 10 Tf (Document fictif - demonstration Sijil) Tj ET';
        $objs = ['', '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 420 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $out = "%PDF-1.4\n"; $off = [];
        for ($i = 1; $i <= 5; $i++) { $off[$i] = strlen($out); $out .= $i . " 0 obj\n" . $objs[$i] . "\nendobj\n"; }
        $xref = strlen($out); $out .= "xref\n0 6\n0000000000 65535 f \n";
        for ($j = 1; $j <= 5; $j++) $out .= sprintf('%010d', $off[$j]) . " 00000 n \n";
        $out .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return base64_encode($out);
    }
    /** « T8R21T2 » : alternance de jours de travail / repos, répétée à chaque mois à partir du 1er. */
    private static function jours(string $plan, int $last): array {
        $days = [];
        if (preg_match_all('/([TR])(\d+)/', $plan, $m, PREG_SET_ORDER)) foreach ($m as $x) for ($k = 0; $k < (int)$x[2]; $k++) $days[] = $x[1];
        while (count($days) < 31) $days[] = '';
        $days = array_slice($days, 0, 31);
        foreach ($days as $i => $v) if ($i >= $last) $days[$i] = '';
        return $days;
    }
    private static function setPassword(string $email, string $password): void {
        $all = Agents::list(); $found = false;
        foreach ($all as &$a) if (mb_strtolower($a['email']) === $email) { $c = Auth::rawCredentials($password); $a['password_hash'] = $c['password_hash']; $a['salt'] = $c['salt']; $found = true; }
        unset($a);
        if ($found) Store::writeTable('Agents', $all);
    }
    private static function essai(string $nom, callable $fn) { try { return $fn(); } catch (Throwable $e) { error_log('Démonstration, ' . $nom . ' : ' . $e->getMessage()); return null; } }

    /** Remplit l'entreprise courante (l'espace DEMO doit être l'espace actif, avec son administrateur). */
    public static function seed(): array {
        $today = Dates::today(); $ym = substr($today, 0, 7); $m1 = Dates::addMonths($ym, -1); $m2 = Dates::addMonths($ym, -2);
        $debut = Dates::addMonths($ym, -9) . '-01';
        $admin = null; foreach (Agents::list() as $a) if ($a['role'] === 'admin') { $admin = $a; break; }
        if (!$admin) throw httpErr("Démonstration : administrateur introuvable");
        $adminEmail = self::emailOf('demo');
        // l'administrateur de la démonstration
        $all0 = Agents::list();
        foreach ($all0 as &$a) if ($a['id'] === $admin['id']) { $a['nom'] = 'Administrateur démo'; $a['email'] = $adminEmail; $a['acces_setup'] = '1'; }
        unset($a); Store::writeTable('Agents', $all0);
        $admin = Agents::get($admin['id']);
        Params::set(['prestataire_nom' => self::SOCIETE, 'prestataire_adresse' => "Zone d'activité, Hassi Demo", 'prestataire_ville' => 'Hassi Demo', 'prestataire_activite' => 'Mise à disposition de personnel et de matériel', 'prestataire_capital' => '10 000 000,00 DA',
            'direction_email' => '', 'client_nom' => 'ENERGIE DU SUD', 'client_entete' => "DIRECTION RÉGIONALE\nHASSI DEMO", 'signature_client' => 'P/ENERGIE DU SUD', 'signature_prestataire' => 'P/SARL HORIZON SERVICES', 'jours_travail' => '28', 'jours_repos' => '28', 'contrat_strict' => '1', 'attachement_pointage' => '1', 'facturation' => '1', 'chef_exports' => 'tous']);
        $C = self::CONTRAT;
        Contrats::saveContrats([['numero' => $C, 'client' => 'ENERGIE DU SUD Division Production Direction Régionale Hassi Demo', 'objet' => 'Mise à disposition de personnel et de matériel pour les opérations de maintenance du site', 'date_contrat' => '15/01/2025',
            'ref_mois' => $m2, 'ref_attachement' => 9, 'rep_prestataire' => '', 'rep_client' => 'DP DEMO', 'date_debut' => $debut, 'duree_mois' => '24', 'client_email' => self::emailOf('demo-client')]]);
        Contrats::saveFonctions([
            ['contrat' => $C, 'designation' => 'Technicien Électricien', 'libelle' => 'Technicien électricien', 'positions' => 3, 'delai' => 540, 'prix_unitaire' => 14000, 'qte_precedente_ref' => 600],
            ['contrat' => $C, 'designation' => 'Soudeur qualifié', 'libelle' => 'Soudeur', 'positions' => 3, 'delai' => 540, 'prix_unitaire' => 12500, 'qte_precedente_ref' => 600],
            ['contrat' => $C, 'designation' => 'Chauffeur poids lourd', 'libelle' => 'Chauffeur poids lourd', 'positions' => 2, 'delai' => 540, 'prix_unitaire' => 12500, 'qte_precedente_ref' => 300],
            ['contrat' => $C, 'designation' => 'Magasinier', 'libelle' => 'Magasinier', 'positions' => 2, 'delai' => 540, 'prix_unitaire' => 9500, 'qte_precedente_ref' => 300],
            ['contrat' => $C, 'designation' => 'Camion 2,5 tonnes', 'libelle' => 'Camion 2,5 T', 'positions' => 3, 'delai' => 540, 'prix_unitaire' => 9500, 'qte_precedente_ref' => 0, 'nature' => 'vehicule'],
            ['contrat' => $C, 'designation' => 'Rétrochargeur', 'libelle' => 'Rétrochargeur', 'positions' => 2, 'delai' => 540, 'prix_unitaire' => 16000, 'qte_precedente_ref' => 0, 'nature' => 'vehicule'],
            ['contrat' => $C, 'designation' => 'Véhicule 4x4', 'libelle' => 'Véhicule 4x4', 'positions' => 3, 'delai' => 540, 'prix_unitaire' => 7500, 'qte_precedente_ref' => 0, 'nature' => 'vehicule']]);
        Contrats::ensureClientAccounts($admin); // compte de consultation du client (demo-client)

        // responsable d'équipe, agents et matériel (créés par le responsable : il en devient le chef)
        $chef = Agents::create($admin, ['nom' => 'KARIM BENSALEM', 'email' => self::emailOf('demo-chef'), 'role' => 'chef', 'fonction' => 'Magasinier', 'contrat' => $C, 'affectation' => 'Hassi Demo', 'password' => self::PASSWORD . 'demo'])['agent'];
        $chefU = Agents::get($chef['id']);
        $gens = [['SAMIR HAMLAOUI', 'Technicien électricien', 'T8R21T2', 'demo-agent'], ['NADIR CHERIF', 'Technicien électricien', 'T22R9'], ['YACINE MEZIANE', 'Soudeur', 'T21R10'], ['AMINE BOUDIAF', 'Technicien électricien', 'T25R6'],
            ['WALID TEBBAL', 'Technicien électricien', 'T12R19'], ['SOFIANE LAKHDARI', 'Soudeur', 'R3T21R7'], ['RACHID BELKACEM', 'Soudeur', 'R18T13'], ['HOCINE AMRANI', 'Soudeur', 'R14T17'],
            ['FARID OUALI', 'Magasinier', 'R8T23'], ['LYES MAHDI', 'Chauffeur poids lourd', 'R18T13'], ['TAREK ZIANI', 'Chauffeur poids lourd', 'T15R16']];
        $materiel = [['2514 118 16 Isuzu', 'Camion 2,5 T', 'T31'], ['2514 227 16 Hyundai', 'Camion 2,5 T', 'T14R3T10R4'], ['0871 342 16 JCB', 'Rétrochargeur', 'T20R11'], ['1203 455 16 Hilux', 'Véhicule 4x4', 'T31'], ['1203 566 16 Cruiser', 'Véhicule 4x4', 'T9R2T20']];
        $ids = []; $plans = [['KARIM BENSALEM', $chef['id'], 'R8T23']];
        foreach ($gens as $i => $g) {
            $email = !empty($g[3]) ? self::emailOf($g[3]) : 'agent' . ($i + 1) . self::DOMAIN;
            $a = Agents::create($chefU, ['nom' => $g[0], 'email' => $email, 'fonction' => $g[1], 'contrat' => $C, 'affectation' => 'Hassi Demo', 'password' => self::PASSWORD . 'demo'])['agent'];
            $ids[$g[0]] = $a['id']; $plans[] = [$g[0], $a['id'], $g[2]];
        }
        foreach ($materiel as $g) {
            $v = Agents::create($chefU, ['type' => 'vehicule', 'nom' => $g[0], 'fonction' => $g[1], 'contrat' => $C, 'affectation' => 'Hassi Demo'])['agent'];
            $plans[] = [$g[0], $v['id'], $g[2]];
        }
        // mots de passe publics de la démonstration
        foreach (array_keys(self::PROFILS) as $k) self::setPassword(self::emailOf($k), self::PASSWORD);

        // pointage réel : les deux mois précédents, puis le mois en cours jusqu'à hier (le reste s'affiche en « prévu »)
        $hier = (int)substr($today, 8, 2) - 1; $lignes = [];
        foreach ([[$m2, 31], [$m1, 31], [$ym, $hier]] as $m) {
            if ($m[1] > 0) $lignes[] = ['key' => $m[0], 'lignes' => array_map(fn($p) => ['id' => $p[1], 'jours' => self::jours($p[2], $m[1])], $plans)];
        }
        Pointage::importEntries($lignes, 'remplacer');

        // un type de demande personnalisé, des documents, des demandes à tous les stades, une remarque du client
        self::essai('types de demande', fn() => Demandes::typesSave($admin, ['builtin' => new stdClass(), 'custom' => [['label' => 'Certificat de travail', 'doc' => 'certificat_travail', 'propose' => true]]]));
        $cert = ''; self::essai('type personnalisé', function () use (&$cert) { foreach (Demandes::typesConfig()['custom'] ?? [] as $c) if (preg_match('/certificat/i', (string)($c['label'] ?? ''))) $cert = (string)($c['cle'] ?? ''); });
        $docAmine = self::essai('document', function () use ($admin, $ids, $ym) {
            $d = Documents::depotAdd($admin, ['nom' => 'FDP_Boudiaf_Septembre.pdf', 'mime' => 'application/pdf', 'base64' => self::pdfBase64('FICHE DE PAIE'), 'agent_id' => $ids['AMINE BOUDIAF'], 'type' => 'fiche_emolument']);
            Documents::depotUpdate($admin, $d['id'], ['agent_id' => $ids['AMINE BOUDIAF'], 'type' => 'fiche_emolument', 'champs' => ['mois' => 'septembre ' . substr($ym, 0, 4)]]);
            Documents::depotValider($admin, [$d['id']], true);
            $l = Documents::list($admin, $ids['AMINE BOUDIAF']); return $l && isset($l[0]) ? $l[0]['id'] : '';
        });
        $dep = Dates::addDays($today, 12);
        $dS = self::essai('demande', fn() => Demandes::create(Agents::get($ids['SAMIR HAMLAOUI']), ['type' => 'titre_conge', 'date_debut' => $dep, 'date_fin' => Dates::addDays($dep, 27), 'message' => 'Retour famille']));
        $dS2 = self::essai('demande', fn() => Demandes::create(Agents::get($ids['SAMIR HAMLAOUI']), ['type' => 'attestation_cnas', 'message' => 'Pour mon dossier CNAS']));
        $dA = self::essai('demande', fn() => Demandes::create(Agents::get($ids['AMINE BOUDIAF']), ['type' => 'fiche_emolument', 'message' => 'Septembre']));
        $dN = self::essai('demande', fn() => Demandes::create(Agents::get($ids['NADIR CHERIF']), ['type' => 'attestation_travail', 'message' => 'Dossier bancaire']));
        $dC = []; if ($cert !== '') foreach (['WALID TEBBAL', 'SOFIANE LAKHDARI', 'RACHID BELKACEM'] as $n) $dC[] = self::essai('demande', fn() => Demandes::create($chefU, ['type' => $cert, 'agent_id' => $ids[$n], 'message' => '']));
        self::essai('réponses', function () use ($chefU, $admin, $dS2, $dA, $dN, $dC, $docAmine) {
            if ($dS2) Demandes::repondre($chefU, $dS2['id'], 'refusee', 'Dossier incomplet : joindre la photocopie de la carte Chaïfa.');
            $aEnvoyer = array_values(array_filter(array_merge([$dA, $dN], array_slice($dC, 0, 2))));
            foreach ($aEnvoyer as $d) Demandes::repondre($chefU, $d['id'], 'acceptee', '');
            $e1 = Demandes::envoyerDirection($chefU, [$dA['id'], $dN['id']], '');
            if (!empty($e1['envoi'])) Demandes::traiterEnvoi($admin, $e1['envoi']['id'], 'acceptee', 'Documents prêts à retirer.');
            if ($dA && $docAmine) Demandes::cloturer($admin, $dA['id'], $docAmine);
            $rest = array_map(fn($d) => $d['id'], array_values(array_filter(array_slice($dC, 0, 2))));
            if ($rest) Demandes::envoyerDirection($chefU, $rest, '');
        });
        self::essai('remarque du client', function () use ($ids, $today, $ym) {
            $client = null; foreach (Agents::list() as $a) if ($a['role'] === 'client') { $client = $a; break; }
            $jourRem = Dates::addDays($today, -4); if (substr($jourRem, 0, 7) !== $ym) $jourRem = $ym . '-01';
            if ($client) Remarques::add($client, ['agent_id' => $ids['FARID OUALI'], 'date' => $jourRem, 'texte' => 'Merci de vérifier ce jour : le magasin était fermé.']);
        });
        return ['agents' => count($plans), 'mois' => count($lignes)];
    }

    /** Création (première fois, éditeur) ou remise à zéro de l'entreprise de démonstration. Sans utilisateur : appel de cron.php (la société existe déjà). */
    public static function reset(?array $user): array {
        $c = Tenants::find(self::CODE);
        if (!$c || $c['classeur_id'] === '') {
            Tenants::requireOwner($user);
            Tenants::create($user, ['code' => self::CODE, 'nom' => self::SOCIETE, 'admin_email' => self::emailOf('demo'), 'admin_password' => substr(bin2hex(random_bytes(8)), 0, 12), 'statut' => 'essai', 'contact' => 'Démonstration']);
        } elseif ($user) {
            Tenants::requireOwner($user);
        }
        $r = Tenants::dans(self::CODE, function () { Setup::vider('tout', 'VIDER'); return self::seed(); });
        Store::withPrefixe('', fn() => Props::set('DEMO_LAST', Dates::today()));
        $comptes = []; foreach (self::PROFILS as $k => $p) $comptes[] = ['identifiant' => $k, 'role' => $p['label']];
        return ['ok' => true, 'agents' => $r['agents'], 'lien' => Tenants::lien(self::CODE), 'comptes' => $comptes, 'motdepasse' => self::PASSWORD];
    }
    /** Appelée par cron.php : remise à zéro une fois par jour, après 3 h (heure d'Alger). */
    public static function tick(): ?array {
        if (!self::available()) return null;
        return Store::withPrefixe('', function () {
            if (Props::get('DEMO_LAST') === Dates::today()) return null;
            if ((new DateTime('now', new DateTimeZone('Africa/Algiers')))->format('H:i') < '03:00') return null;
            return self::reset(null);
        });
    }
    public static function status(): array {
        $c = self::registered();
        return ['existe' => $c !== null, 'lien' => $c ? Tenants::lien(self::CODE) : '', 'derniere' => Store::withPrefixe('', fn() => Props::get('DEMO_LAST') ?? ''), 'comptes' => array_keys(self::PROFILS), 'motdepasse' => self::PASSWORD];
    }
}
