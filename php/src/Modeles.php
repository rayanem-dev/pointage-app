<?php
/** Documents RH préremplis (miroir de Modeles.gs) : certificat de travail, attestation de travail, titre de congé. Aperçu HTML, PDF fabriqué par ModelePdf (sans bibliothèque), rangé comme un dépôt. */
final class Modeles {
    const TYPES = ['certificat_travail' => 'Certificat de Travail', 'attestation_travail' => 'Attestation de Travail', 'titre_conge' => 'Titre de congé'];
    const CHAMPS = [
        'certificat_travail' => ['numero', 'qualite', 'civilite', 'nom', 'prenom', 'date_naissance', 'lieu_naissance', 'nss', 'fonction', 'date_debut', 'date_fin', 'ville', 'date_doc', 'signataire'],
        'attestation_travail' => ['numero', 'civilite', 'nom', 'prenom', 'date_naissance', 'lieu_naissance', 'nss', 'fonction', 'date_debut', 'date_fin', 'ville', 'date_doc', 'signataire'],
        'titre_conge' => ['numero', 'nom', 'prenom', 'fonction', 'destination', 'nature', 'jours', 'date_debut', 'date_fin', 'reprise', 'transport', 'ville', 'date_doc', 'signataire', 'derniere_reprise', 'jours_presence', 'droit', 'relicat', 'expiration'],
    ];
    const DATES = ['date_naissance', 'date_debut', 'date_fin', 'reprise', 'date_doc', 'derniere_reprise', 'expiration'];
    public static function peut(?array $u): bool { return $u && ($u['role'] === 'admin' || ($u['role'] === 'chef' && ($u['acces_rh'] ?? '') === '1')); }
    private static function exiger(?array $u): void { if (!self::peut($u)) throw httpErr("Réservé à l'administrateur et aux responsables autorisés", 'FORBIDDEN'); }
    private static function agentDe(array $u, $id): array {
        $a = null; foreach (Agents::visibleTo($u) as $x) if ($x['id'] === $id) $a = $x;
        if (!$a && $u['role'] === 'admin') $a = Agents::get((string)$id);
        if (!$a) throw httpErr("Cet agent n'est pas dans votre groupe", 'FORBIDDEN');
        if (($a['type'] ?? '') === 'vehicule') throw httpErr("Un véhicule n'a pas de documents RH");
        return $a;
    }
    private static function texte($v): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x{0000}-\x{001f}]+/u', ' ', (string)($v ?? '')))), 0, 160); }
    private static function societe(): array {
        $p = Params::get();
        return ['nom' => $p['prestataire_nom'] ?? '', 'adresse' => trim(preg_replace('/\s*\n\s*/', ' ', (string)($p['prestataire_adresse'] ?? ''))), 'ville' => $p['prestataire_ville'] ?? '', 'employeur' => $p['prestataire_employeur'] ?? '', 'logo' => ($p['logo_prestataire_id'] ?? '') !== '' ? (Params::logoView('prestataire')['apercu'] ?? '') : ''];
    }
    private static function nomPrenom(string $nom): array { $t = preg_split('/\s+/', trim($nom)); $n = array_shift($t); return ['nom' => mb_strtoupper((string)$n), 'prenom' => implode(' ', $t)]; }

    public static function donnees(array $user, ?array $o): array {
        self::exiger($user); $o = $o ?: [];
        $type = isset(self::TYPES[$o['type'] ?? '']) ? $o['type'] : ''; if (!$type) throw httpErr('Type de document invalide');
        $a = self::agentDe($user, $o['agent_id'] ?? ''); $soc = self::societe(); $np = self::nomPrenom($a['nom']);
        $f = []; foreach (Store::readTable('FichesRH') as $x) if ($x['agent_id'] === $a['id']) $f = $x;
        $c = ['numero' => '', 'civilite' => 'Monsieur', 'nom' => $np['nom'], 'prenom' => $np['prenom'], 'fonction' => mb_strtoupper($a['fonction'] ?? ''), 'ville' => $soc['ville'], 'date_doc' => Dates::today(), 'signataire' => 'LA DIRECTION',
            'date_naissance' => $f['date_naissance'] ?? '', 'lieu_naissance' => mb_strtoupper($f['lieu_naissance'] ?? ''), 'nss' => $f['nss'] ?? '', 'date_debut' => Dates::isDate($a['date_entree'] ?? '') ? $a['date_entree'] : ($a['contrat_debut'] ?? ''), 'date_fin' => '', 'qualite' => 'Gérant'];
        if ($type === 'attestation_travail') $c['date_fin'] = Dates::today();
        if ($type === 'certificat_travail') { $fc = Agents::contratDates($a)['fin'] ?? ''; $c['date_fin'] = (Dates::isDate($fc) && $fc < Dates::today()) ? $fc : Dates::today(); } // certificat : fin du contrat de l'agent si elle est passée, sinon aujourd'hui // attestation : de la date de recrutement (date_debut) à aujourd'hui, modifiable
        $manque = [];
        if ($type !== 'titre_conge') { if (!$c['date_naissance']) $manque[] = 'date de naissance'; if (!$c['lieu_naissance']) $manque[] = 'lieu de naissance'; if (!$c['nss']) $manque[] = 'n° de sécurité sociale'; if (!$c['date_debut']) $manque[] = "date d'entrée"; }
        else {
            $d = null; if (!empty($o['demande_id'])) foreach (Store::readTable('Demandes') as $x) if ($x['id'] === $o['demande_id'] && $x['agent_id'] === $a['id']) $d = $x;
            $repos = (int)(Agents::rotationParams($a, Params::get())['jours_repos'] ?? 0);
            $c['date_debut'] = $d && Dates::isDate($d['date_debut']) ? $d['date_debut'] : ''; $c['date_fin'] = $d && Dates::isDate($d['date_fin']) ? $d['date_fin'] : '';
            if ($c['date_debut'] && !$c['date_fin'] && $repos) $c['date_fin'] = Dates::addDays($c['date_debut'], $repos - 1);
            $c['reprise'] = $c['date_fin'] ? Dates::addDays($c['date_fin'], 1) : ''; $c['jours'] = $c['date_debut'] && $c['date_fin'] ? (string)(Dates::diffDays($c['date_debut'], $c['date_fin']) + 1) : ($repos ? (string)$repos : '');
            $c['destination'] = ''; $c['nature'] = 'Congé de récupération'; $c['transport'] = 'Tous les moyens.'; $c['derniere_reprise'] = ''; $c['jours_presence'] = ''; $c['droit'] = ''; $c['relicat'] = '';
            $c['expiration'] = Agents::contratDates($a)['fin'];
        }
        $out = []; foreach (self::CHAMPS[$type] as $k) $out[$k] = $c[$k] ?? '';
        return ['type' => $type, 'titre' => self::TYPES[$type], 'agent' => ['id' => $a['id'], 'nom' => $a['nom']], 'champs' => $out, 'societe' => ['nom' => $soc['nom'], 'adresse' => $soc['adresse'], 'employeur' => $soc['employeur'], 'logo' => $soc['logo'] !== ''], 'manque' => $manque];
    }

    // ----- aperçu HTML (même mise en page que la version Apps Script) -----
    private static function esc($t): string { return htmlspecialchars((string)($t ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function fr($iso, string $sep): string { return $iso && Dates::isDate($iso) ? substr($iso, 8, 2) . $sep . substr($iso, 5, 2) . $sep . substr($iso, 0, 4) : ''; }
    private static function ligne(string $lib, $val, string $extra = ''): string { return '<tr><td class="l">' . self::esc($lib) . ' :</td><td class="v">' . self::esc($val) . $extra . '</td></tr>'; }
    private static function entete(array $soc, $numero, string $annee): string {
        return '<div class="bandeau">' . self::esc($soc['nom']) . ($soc['adresse'] ? ' - ' . self::esc($soc['adresse']) : '') . '</div>' .
            '<table class="tete"><tr><td class="logo">' . ($soc['logo'] ? '<img src="' . $soc['logo'] . '" style="max-height:70px;max-width:190px">' : '') . '</td><td class="ste"><b>' . self::esc($soc['nom']) . '</b><br><b>' . self::esc($soc['adresse']) . '</b>' .
            ($soc['employeur'] ? "<br><b>N° D'EMPLOYEUR : " . self::esc($soc['employeur']) . '</b>' : '') . '<br><span class="num">N° : ' . ($numero ? self::esc($numero) : '&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;/' . $annee) . '</span></td></tr></table>';
    }
    private static function pied(array $c, string $titre, string $sep): string {
        return '<p class="fait">Fait à ' . self::esc($c['ville']) . ' le : ' . self::fr($c['date_doc'], $sep) . '</p><p class="sign"><b><u>' . self::esc($c['signataire'] ?: 'LA DIRECTION') . '</u></b></p><div class="bas">' . self::esc($titre) . '</div>';
    }
    const CSS = 'body{font-family:"Times New Roman",Times,serif;font-size:13pt;color:#000;margin:28px 46px}.bandeau{font-size:9pt;border-bottom:1px solid #000;padding-bottom:3px;letter-spacing:1px}.tete{margin:10px auto 0 60px}.tete td{vertical-align:middle;padding:0 14px 0 0}.ste{font-size:12pt;line-height:1.35}.num{font-size:12pt}'
        . 'h1{text-align:center;font-size:23pt;text-decoration:underline;margin:38px 0 34px}p{margin:10px 0;line-height:1.6}table.c{margin:6px 0 6px 0;border-collapse:collapse}table.c td{padding:5px 4px;font-size:13pt}td.l{text-align:right;width:300px}td.v{font-weight:bold}'
        . '.fait{margin:46px 0 4px 55%}.sign{margin:0 0 0 62%}.bas{position:fixed;bottom:18px;left:46px;right:46px;border-top:1px solid #000;font-size:9pt;padding:3px 0 0 40px}.cadre{border:1px solid #000;margin-top:26px;padding:6px 12px;font-size:11pt}.cadre td{padding:3px 4px;font-size:11pt}.imp{text-align:center;font-weight:bold;font-size:11pt;margin-top:14px}';
    private static function chiffre($v): ?float { return $v === '' || $v === null || !is_numeric($v) ? null : (float)$v; }
    private static function nb(?float $v): string { return $v === null ? '' : (string)(floor($v) == $v ? (int)$v : $v); }
    private static function page(string $type, array $c, array $soc): string {
        $annee = substr($c['date_doc'] ?: Dates::today(), 0, 4); $e = fn($x) => self::esc($x);
        if ($type === 'titre_conge') {
            $droit = self::chiffre($c['droit']); $rel = self::chiffre($c['relicat']); $dem = self::chiffre($c['jours']); $total = $droit === null && $rel === null ? null : ($droit ?? 0) + ($rel ?? 0); $reste = $total === null || $dem === null ? null : $total - $dem;
            $detail = false; foreach (['derniere_reprise', 'jours_presence', 'droit', 'relicat'] as $k) if (($c[$k] ?? '') !== '') $detail = true;
            $dl = fn($lib, $v) => '<tr><td style="text-align:right;width:200px">' . $e($lib) . ' :</td><td><b>' . $e($v) . '</b></td></tr>';
            $corps = '<h1>Titre de congé</h1><table class="c">' . self::ligne('Nom & Prénom', trim($c['nom'] . ' ' . $c['prenom'])) . self::ligne('Fonction', $c['fonction']) . self::ligne('Destination', $c['destination']) . self::ligne('Nature congé', $c['nature']) . self::ligne('Nombre de jours congé', $c['jours']) .
                self::ligne('Date de départ congé', self::fr($c['date_debut'], '/'), '<span style="font-weight:normal;margin-left:110px">Au : </span>' . self::fr($c['date_fin'], '/')) . self::ligne('Date de reprise', self::fr($c['reprise'], '/')) . self::ligne('Moyen de transport', $c['transport']) . '</table>' . self::pied($c, 'Titre de congé', '/') .
                '<div style="width:52%;margin-top:-34px;font-size:11pt">Observation<div style="border:1px solid #000;height:118px"></div></div><p class="imp">Important : Ce titre doit être remis à l\'administration après retour du congé.</p>';
            if ($detail || ($c['expiration'] ?? '') !== '') $corps .= '<div class="cadre"><p style="text-align:center;margin:2px 0 6px"><b>Détail calcul du droit de congé</b></p><table style="width:100%"><tr><td style="vertical-align:top;width:50%"><table>' . ($c['derniere_reprise'] ? $dl('Dernière reprise', self::fr($c['derniere_reprise'], '/')) : '') . ($c['expiration'] ? $dl('Expiration Contrat', self::fr($c['expiration'], '/')) : '') . '</table></td><td style="vertical-align:top"><table>' .
                ($detail ? $dl('Jours présence', $c['jours_presence']) . $dl('Droit au congé', $c['droit']) . $dl('Relicat', $c['relicat']) . $dl('Total droit', self::nb($total)) . $dl('Congé demandé', $c['jours']) . $dl('Reste', self::nb($reste)) : '') . '</table></td></tr></table></div>';
        } else {
            $cert = $type === 'certificat_travail'; $fem = ($c['civilite'] ?? '') === 'Madame';
            $corps = '<h1>' . ($cert ? 'Certificat de Travail' : 'Attestation de Travail') . '</h1><p>Nous soussignés' . ($cert ? ' ' . $e($c['qualite'] ?: 'Gérant') . ' de la' : '') . ' ' . $e($soc['nom']) . ($soc['adresse'] ? ' Sise à ' . $e($soc['adresse']) : '') . ($cert ? ', certifie par la présente que :' : ' atteste par la présente que :') . '</p><p>' . $e($c['civilite'] ?: 'Monsieur') . ' :</p>' .
                '<table class="c">' . self::ligne('Nom', $c['nom']) . self::ligne('Prénom', $c['prenom']) . self::ligne('Date de naissance', self::fr($c['date_naissance'], '-')) . self::ligne('Lieu de naissance', $c['lieu_naissance']) . self::ligne('N° de Sécurité Sociale', $c['nss']) . '</table>' .
                '<p>' . ($cert ? 'A été employé' . ($fem ? 'e' : '') . ' au sein de notre société' : 'Est employé' . ($fem ? 'e' : '') . ' au sein de notre société :') . '</p>' .
                '<table class="c">' . self::ligne('En qualité de', $c['fonction']) . self::ligne('Est ce depuis', self::fr($c['date_debut'], '-'), ($cert || $c['date_fin']) ? '<span style="font-weight:normal;margin-left:80px">Au : </span>' . self::fr($c['date_fin'], '-') : '<span style="font-weight:normal;margin-left:80px">à ce jour.</span>') . '</table>' .
                '<p>' . ($cert ? 'Le présent certificat lui est délivré' : 'La présente attestation lui est délivrée') . ' pour servir et faire valoir ce que de droit.</p>' . self::pied($c, $cert ? 'Certificat de travail' : 'Attestation de travail', '-');
        }
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' . self::CSS . '</style></head><body>' . self::entete($soc, $c['numero'] ?? '', $annee) . $corps . '</body></html>';
    }
    private static function nettoyer(string $type, ?array $champs): array {
        $c = []; $champs = $champs ?: [];
        foreach (self::CHAMPS[$type] as $k) { $v = self::texte($champs[$k] ?? ''); $c[$k] = in_array($k, self::DATES, true) ? (Dates::isDate($v) ? $v : '') : $v; }
        if (array_key_exists('civilite', $c) && $c['civilite'] !== 'Madame') $c['civilite'] = 'Monsieur';
        foreach (self::CHAMPS['titre_conge'] as $k) $c[$k] = $c[$k] ?? ''; foreach (self::CHAMPS['certificat_travail'] as $k) $c[$k] = $c[$k] ?? ''; // clés absentes du type : vides
        return $c;
    }
    private static function verifier(string $type, array &$c): void {
        $m = [];
        if (!$c['nom']) $m[] = 'nom'; if (!$c['date_doc']) $m[] = 'date du document'; if (!$c['ville']) $m[] = 'ville';
        if ($type !== 'titre_conge') {
            if (!$c['fonction']) $m[] = 'fonction'; if (!$c['date_debut']) $m[] = "date d'entrée"; if ($type === 'certificat_travail' && !$c['date_fin']) $m[] = 'date de fin';
            if ($c['date_fin'] && $c['date_fin'] < $c['date_debut']) throw httpErr('La date de fin précède la date de début');
        } else {
            if (!$c['date_fin'] && $c['date_debut'] && (int)$c['jours'] >= 1) $c['date_fin'] = Dates::addDays($c['date_debut'], (int)$c['jours'] - 1);
            if (!$c['date_fin'] && $c['reprise']) $c['date_fin'] = Dates::addDays($c['reprise'], -1);
            if (!$c['date_debut']) $m[] = 'date de départ'; if (!$c['date_fin']) $m[] = 'date de fin du congé';
            if ($c['date_fin'] && $c['date_fin'] < $c['date_debut']) throw httpErr('La date de fin précède la date de départ');
            if (!$c['reprise'] && $c['date_fin']) $c['reprise'] = Dates::addDays($c['date_fin'], 1);
            if (!$c['jours'] && $c['date_debut'] && $c['date_fin']) $c['jours'] = (string)(Dates::diffDays($c['date_debut'], $c['date_fin']) + 1);
        }
        if ($m) throw httpErr('À compléter : ' . implode(', ', $m));
    }
    private static function nomFichier(string $type, array $c): string {
        $dt = $type === 'titre_conge' ? $c['date_debut'] : $c['date_doc'];
        return ['certificat_travail' => 'certificat de travail ', 'attestation_travail' => 'attestation de travail ', 'titre_conge' => 'titre de conge '][$type] . $dt . '.pdf';
    }
    public static function html(array $user, ?array $o): array {
        self::exiger($user); $o = $o ?: []; if (!isset(self::TYPES[$o['type'] ?? ''])) throw httpErr('Type de document invalide');
        self::agentDe($user, $o['agent_id'] ?? ''); $c = self::nettoyer($o['type'], $o['champs'] ?? []); self::verifier($o['type'], $c);
        return ['html' => self::page($o['type'], $c, self::societe())];
    }
    public static function generer(array $user, ?array $o): array {
        self::exiger($user); $o = $o ?: [];
        $type = isset(self::TYPES[$o['type'] ?? '']) ? $o['type'] : ''; if (!$type) throw httpErr('Type de document invalide');
        $a = self::agentDe($user, $o['agent_id'] ?? ''); $c = self::nettoyer($type, $o['champs'] ?? []); self::verifier($type, $c);
        $pdf = ModelePdf::build($type, $c, self::societe());
        $doc = Documents::upload($user, ['agent_id' => $a['id'], 'type' => $type, 'nom' => self::nomFichier($type, $c), 'mime' => 'application/pdf', 'base64' => base64_encode($pdf)]);
        return ['document' => $doc, 'agent' => $a['nom']];
    }
}
