<?php
/** Mise en page PDF des documents RH (certificat de travail, attestation de travail, titre de congé), sans bibliothèque : police standard Helvetica, accents français. */
final class ModelePdf {
    private string $ops = ''; private array $imgs = [];
    private const PW = 595.0; private const PH = 842.0; private const L = 46.0; private const R = 549.0;
    private function Y(float $top): float { return round(self::PH - $top, 2); }
    private function t(string $s, float $x, float $y, float $size = 12, bool $bold = false, string $align = 'l', bool $ul = false): float {
        $w = SheetPdf::width($s, $size, $bold);
        $x = $align === 'c' ? $x - $w / 2 : ($align === 'r' ? $x - $w : $x);
        $this->ops .= 'BT /F' . ($bold ? 2 : 1) . ' ' . round($size, 2) . ' Tf 1 0 0 1 ' . round($x, 2) . ' ' . $this->Y($y) . ' Tm (' . SheetPdf::esc(SheetPdf::enc($s)) . ") Tj ET\n";
        if ($ul && $s !== '') $this->ops .= '0.6 w ' . round($x, 2) . ' ' . $this->Y($y + 2) . ' m ' . round($x + $w, 2) . ' ' . $this->Y($y + 2) . " l S\n";
        return $w;
    }
    private function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.6): void { $this->ops .= "$w w " . round($x1, 2) . ' ' . $this->Y($y1) . ' m ' . round($x2, 2) . ' ' . $this->Y($y2) . " l S\n"; }
    private function box(float $x, float $y, float $w, float $h): void { $this->ops .= '0.6 w ' . round($x, 2) . ' ' . $this->Y($y + $h) . ' ' . round($w, 2) . ' ' . round($h, 2) . " re S\n"; }
    private function para(string $s, float $y, float $size = 12): float { foreach (SheetPdf::wrap($s, self::R - self::L, $size, false) as $ln) { $this->t($ln, self::L, $y, $size); $y += $size * 1.65; } return $y; }
    private static function fr(?string $iso, string $sep): string { return $iso && Dates::isDate($iso) ? substr($iso, 8, 2) . $sep . substr($iso, 5, 2) . $sep . substr($iso, 0, 4) : ''; }
    private function ligne(string $lib, string $val, float $y, string $extra = '', float $xl = 290.0): float {
        $this->t($lib . ' :', $xl, $y, 12, false, 'r'); $w = $this->t($val, $xl + 8, $y, 12, true);
        if ($extra !== '') $this->t($extra, $xl + 8 + $w + 50, $y, 12);
        return $y + 22;
    }
    private function logo(array $soc): ?array {
        $id = Params::get()['logo_prestataire_id'] ?? ''; if (!$id) return null; $b = Files::bytes($id); if ($b === null) return null;
        $d = @getimagesizefromstring($b); if (!$d) return null;
        if ($d[2] !== IMAGETYPE_JPEG || ($d['channels'] ?? 3) !== 3) {
            if (!function_exists('imagecreatefromstring')) return null;
            $g = @imagecreatefromstring($b); if (!$g) return null; $w = imagesx($g); $h = imagesy($g);
            $f = imagecreatetruecolor($w, $h); imagefill($f, 0, 0, imagecolorallocate($f, 255, 255, 255)); imagecopy($f, $g, 0, 0, 0, 0, $w, $h);
            ob_start(); imagejpeg($f, null, 90); $b = (string)ob_get_clean(); $d = [$w, $h];
        }
        return ['bytes' => $b, 'w' => $d[0], 'h' => $d[1]];
    }
    private function entete(array $soc, string $numero, string $annee): void {
        $this->t($soc['nom'] . ($soc['adresse'] ? ' - ' . $soc['adresse'] : ''), self::L, 40, 9); $this->line(self::L, 46, self::R, 46);
        $lg = $this->logo($soc);
        if ($lg) { $mh = 52.0; $mw = 142.0; $s = min($mh / $lg['h'], $mw / $lg['w']); $this->imgs[] = $lg + ['x' => 100.0, 'y' => 56.0, 'dw' => $lg['w'] * $s, 'dh' => $lg['h'] * $s]; }
        $y = 74.0; $x = 300.0;
        $this->t($soc['nom'], $x, $y, 12, true); $y += 16;
        foreach (SheetPdf::wrap($soc['adresse'], self::R - $x, 12, true) as $ln) { $this->t($ln, $x, $y, 12, true); $y += 16; }
        if ($soc['employeur']) { $this->t("N° D'EMPLOYEUR : " . $soc['employeur'], $x, $y, 12, true); $y += 16; }
        $this->t('N° : ' . ($numero !== '' ? $numero : '            /' . $annee), $x, $y, 12);
    }
    private function pied(array $c, string $titre, float $y, string $sep): float {
        $this->t('Fait à ' . $c['ville'] . ' le : ' . self::fr($c['date_doc'] ?? '', $sep), 330, $y, 12);
        $this->t($c['signataire'] ?: 'LA DIRECTION', 360, $y + 22, 12, true, 'l', true);
        $this->line(self::L, 806, self::R, 806); $this->t($titre, self::L + 40, 818, 9);
        return $y + 22;
    }
    public static function build(string $type, array $c, array $soc): string {
        $p = new self(); $annee = substr($c['date_doc'] ?: Dates::today(), 0, 4);
        $p->entete($soc, (string)($c['numero'] ?? ''), $annee);
        if ($type === 'titre_conge') $p->conge($c); else $p->attestation($type, $c, $soc);
        return $p->pdf();
    }
    private function attestation(string $type, array $c, array $soc): void {
        $cert = $type === 'certificat_travail'; $fem = ($c['civilite'] ?? '') === 'Madame';
        $this->t($cert ? 'Certificat de Travail' : 'Attestation de Travail', self::PW / 2, 172, 22, true, 'c', true);
        $y = $this->para('Nous soussignés' . ($cert ? ' ' . ($c['qualite'] ?: 'Gérant') . ' de la' : '') . ' ' . $soc['nom'] . ($soc['adresse'] ? ' Sise à ' . $soc['adresse'] : '') . ($cert ? ', certifie par la présente que :' : ' atteste par la présente que :'), 218);
        $this->t(($c['civilite'] ?: 'Monsieur') . ' :', self::L, $y + 4, 12); $y += 32;
        $y = $this->ligne('Nom', $c['nom'], $y); $y = $this->ligne('Prénom', $c['prenom'], $y); $y = $this->ligne('Date de naissance', self::fr($c['date_naissance'], '-'), $y);
        $y = $this->ligne('Lieu de naissance', $c['lieu_naissance'], $y); $y = $this->ligne('N° de Sécurité Sociale', $c['nss'], $y); $y += 12;
        $this->t(($cert ? 'A été employé' : 'Est employé') . ($fem ? 'e' : '') . ' au sein de notre société' . ($cert ? '' : ' :'), self::L, $y, 12); $y += 28;
        $y = $this->ligne('En qualité de', $c['fonction'], $y); $y = $this->ligne('Est ce depuis', self::fr($c['date_debut'], '-'), $y, ($cert || !empty($c['date_fin'])) ? 'Au : ' . self::fr($c['date_fin'], '-') : 'à ce jour.'); $y += 12;
        $y = $this->para(($cert ? 'Le présent certificat lui est délivré' : 'La présente attestation lui est délivrée') . ' pour servir et faire valoir ce que de droit.', $y);
        $this->pied($c, $cert ? 'Certificat de travail' : 'Attestation de travail', $y + 36, '-');
    }
    private function conge(array $c): void {
        $this->t('Titre de congé', self::PW / 2, 172, 22, true, 'c', true);
        $y = 214.0;
        $y = $this->ligne('Nom & Prénom', trim($c['nom'] . ' ' . $c['prenom']), $y, '', 250); $y = $this->ligne('Fonction', $c['fonction'], $y, '', 250); $y = $this->ligne('Destination', $c['destination'], $y, '', 250);
        $y = $this->ligne('Nature congé', $c['nature'], $y, '', 250); $y = $this->ligne('Nombre de jours congé', $c['jours'], $y, '', 250);
        $y = $this->ligne('Date de départ congé', self::fr($c['date_debut'], '/'), $y, 'Au : ' . self::fr($c['date_fin'], '/'), 250);
        $y = $this->ligne('Date de reprise', self::fr($c['reprise'], '/'), $y, '', 250); $y = $this->ligne('Moyen de transport', $c['transport'], $y, '', 250);
        $yb = $y + 14;
        $this->t('Observation', self::L, $yb + 8, 11); $this->box(self::L, $yb + 14, 262, 80);
        $this->t('Fait à ' . $c['ville'] . ' le : ' . self::fr($c['date_doc'], '/'), 330, $yb + 20, 12);
        $this->t($c['signataire'] ?: 'LA DIRECTION', 360, $yb + 42, 12, true, 'l', true);
        $y = $yb + 116; $this->t("Important : Ce titre doit être remis à l'administration après retour du congé.", self::PW / 2, $y, 11, true, 'c');
        $n = fn($v) => $v === '' || $v === null || !is_numeric($v) ? null : (float)$v; $fmt = fn($v) => $v === null ? '' : (string)(floor($v) == $v ? (int)$v : $v);
        $droit = $n($c['droit']); $rel = $n($c['relicat']); $dem = $n($c['jours']); $total = $droit === null && $rel === null ? null : ($droit ?? 0) + ($rel ?? 0); $reste = $total === null || $dem === null ? null : $total - $dem;
        $detail = false; foreach (['derniere_reprise', 'jours_presence', 'droit', 'relicat'] as $k) if (($c[$k] ?? '') !== '') $detail = true;
        if ($detail || ($c['expiration'] ?? '') !== '') {
            $y += 22; $h = $detail ? 130.0 : 58.0; $this->box(self::L, $y, self::R - self::L, $h);
            $this->t('Détail calcul du droit de congé', self::PW / 2, $y + 16, 11, true, 'c');
            $yy = $y + 38; if ($c['derniere_reprise'] ?? '') { $this->dl('Dernière reprise', self::fr($c['derniere_reprise'], '/'), 62, $yy); $yy += 18; }
            if ($c['expiration'] ?? '') $this->dl('Expiration Contrat', self::fr($c['expiration'], '/'), 62, $yy);
            if ($detail) { $yy = $y + 38; foreach ([['Jours présence', $c['jours_presence']], ['Droit au congé', $c['droit']], ['Relicat', $c['relicat']], ['Total droit', $fmt($total)], ['Congé demandé', $c['jours']], ['Reste', $fmt($reste)]] as [$l, $v]) { $this->dl($l, (string)$v, 330, $yy); $yy += 14; } }
        }
        $this->line(self::L, 806, self::R, 806); $this->t('Titre de congé', self::L + 40, 818, 9);
    }
    private function dl(string $lib, string $v, float $x, float $y): void { $this->t($lib . ' :', $x + 110, $y, 11, false, 'r'); $this->t($v, $x + 118, $y, 11, true); }
    private function pdf(): string {
        $objs = []; $add = function (string $b) use (&$objs) { $objs[] = $b; return count($objs); };
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>'); $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $xo = ''; $ops = $this->ops;
        foreach ($this->imgs as $i => $im) {
            $id = $add('<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($im['bytes']) . " >>\nstream\n" . $im['bytes'] . "\nendstream");
            $xo .= '/Im' . $i . ' ' . $id . ' 0 R '; $ops .= 'q ' . round($im['dw'], 2) . ' 0 0 ' . round($im['dh'], 2) . ' ' . round($im['x'], 2) . ' ' . $this->Y($im['y'] + $im['dh']) . ' cm /Im' . $i . " Do Q\n";
        }
        $stream = gzcompress($ops); $cid = $add('<< /Length ' . strlen($stream) . " /Filter /FlateDecode >>\nstream\n" . $stream . "\nendstream");
        $pagesId = count($objs) + 2;
        $pid = $add('<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' . $f1 . ' 0 R /F2 ' . $f2 . ' 0 R >>' . ($xo ? ' /XObject << ' . $xo . '>>' : '') . ' >> /Contents ' . $cid . ' 0 R >>');
        $add('<< /Type /Pages /Kids [' . $pid . ' 0 R] /Count 1 >>'); $cat = $add('<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>');
        $out = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        foreach ($objs as $i => $b) { $off[$i + 1] = strlen($out); $out .= ($i + 1) . " 0 obj\n" . $b . "\nendobj\n"; }
        $xr = strlen($out); $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objs); $i++) $out .= str_pad((string)$off[$i], 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        return $out . "trailer\n<< /Size " . (count($objs) + 1) . ' /Root ' . $cat . " 0 R >>\nstartxref\n" . $xr . "\n%%EOF\n";
    }
}
