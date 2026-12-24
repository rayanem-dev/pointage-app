<?php
// Page de l'application (interface générée depuis la version Apps Script : voir README).
declare(strict_types=1);
// Ancienne adresse (dossier /sijil du site de la vitrine) : redirection permanente vers l'adresse définitive, code entreprise (?c=…) conservé.
// Deux applications sur la même adresse se disputent le nom de l'appli installée sur le téléphone ; chaque application a son sous-domaine.
$hote = strtolower((string)($_SERVER['HTTP_HOST'] ?? '')); $chemin = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if (preg_match('/^(www\.)?jawladev\.com(:\d+)?$/', $hote) && preg_match('#^/sijil(/|$)#i', $chemin) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $q = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_QUERY);
    header('Location: https://sijil.jawladev.com/' . ltrim(substr($chemin, 6), '/') . ($q !== '' ? '?' . $q : ''), true, 301); header('Cache-Control: no-store'); exit;
}
$f = __DIR__ . '/app.html';
if (!is_file($f)) { http_response_code(500); echo 'app.html manquant : lancez « node appscript/dev/gen-php.js ».'; exit; }
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
// la politique complète (scripts, styles, polices) est posée par .htaccess ; ici, au minimum, la même base
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://accounts.google.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://accounts.google.com; font-src 'self' data: https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self' https:; worker-src 'self' blob: https://cdnjs.cloudflare.com; frame-src 'self' blob: data: https://accounts.google.com; media-src 'self' blob: data:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000');
if (is_file(__DIR__ . '/install.php')) { header('X-Sijil-Alerte: install.php-present'); }
header('Referrer-Policy: same-origin');
// Code entreprise du lien d'invitation (?c=CODE) : transmis à la page, qui le propose à la connexion
$code = preg_replace('/[^A-Z0-9_-]/', '', strtoupper((string)($_GET['c'] ?? '')));
$html = str_replace('window.__CODE = "";', 'window.__CODE = ' . json_encode($code) . ';', (string)file_get_contents($f));
// Installation sur l'écran d'accueil (PWA) : manifeste, icônes et bande « Installer Sijil » (app.html, généré, n'est pas modifié)
$pwa = '<link rel="manifest" href="manifest.json"><meta name="theme-color" content="#16598D">'
     . '<link rel="icon" type="image/png" sizes="32x32" href="favicon-32.png"><link rel="icon" type="image/png" sizes="192x192" href="icon-192.png">'
     . '<link rel="apple-touch-icon" href="apple-touch-icon.png"><meta name="mobile-web-app-capable" content="yes">'
     . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-title" content="Sijil">';
$html = str_replace('</head>', $pwa . '</head>', $html);
// Pied de page : brique « basdepage » (lib) ; l'ancien pied de page et les anciens sélecteurs de l'interface sont masqués
$html = str_replace('</head>', '<style>footer.muted,#prefs{display:none!important}</style></head>', $html);
// La configuration du pied de page (pied.js : BasDePage.monter, copyright JawlaDev -> jawladev.com) est placée dans la page même
$pied = is_file(__DIR__ . '/pied.js') ? '<script>' . str_replace('</script', '<\\/script', (string)file_get_contents(__DIR__ . '/pied.js')) . '</script>' : '';
// Pastille « Installer » : brique boutoninstaller de rayanem-dev/lib (copiée telle quelle), montée ici avec l'icône de Sijil
$installer = '<script src="boutoninstaller.js"></script><script>' . <<<'JS'
(function () {
  function l() { var v = document.documentElement.lang; try { v = localStorage.getItem('pt-lang') || v; } catch (e) { /* ignore */ } return /^(ar|en)/.test(v || '') ? v.slice(0, 2) : 'fr'; }
  BoutonInstaller.monter({ nom: 'Sijil', icone: 'icon-192.png', langue: l(), serviceWorker: 'sw.js', evite: ['header.top', '.bdp-prefs', '.demobar', '.naim-racine'] });
  try { new MutationObserver(function () { BoutonInstaller.maj({ langue: l() }); }).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] }); } catch (e) { /* ignore */ }
})();
JS
 . '</script>';
// Thème saisonnier discret : brique themedynamique de rayanem-dev/lib (copiée telle quelle). « accueil » sur la connexion, « travail » (sans neige ni étoiles) une fois connecté.
$theme = '<link rel="stylesheet" href="themedynamique.css"><script src="themedynamique.js"></script><script>' . <<<'JS'
(function () {
  if (!window.ThemeDynamique) return;
  function l() { var v = document.documentElement.lang; try { v = localStorage.getItem('pt-lang') || v; } catch (e) { /* ignore */ } return /^(ar|en)/.test(v || '') ? v.slice(0, 2) : 'fr'; }
  var mode = null;
  function monter() {
    var m = document.querySelector('header.top') ? 'travail' : 'accueil';
    if (m === mode) return; mode = m;
    try { ThemeDynamique.demonter(); } catch (e) { /* ignore */ }
    var o = { langue: l(), mode: m, theme: { a: '#16598D', b: '#2FB5B4', c: '#C9A24B' } };
    if (m === 'travail') o.entete = 'header.top';
    ThemeDynamique.monter(o);
  }
  monter();
  var t = null;
  try { new MutationObserver(function () { clearTimeout(t); t = setTimeout(monter, 250); }).observe(document.body, { childList: true, subtree: true }); } catch (e) { /* ignore */ }
  try { new MutationObserver(function () { try { ThemeDynamique.maj({ langue: l() }); } catch (e) { /* ignore */ } }).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] }); } catch (e) { /* ignore */ }
})();
JS
 . '</script>';
// Assistant Naïm de JawlaDev (brique naim de rayanem-dev/lib, copiée telle quelle) : chargé après basdepage ; il répond avec les textes de naim-kb.json, rien n'est conservé
$naim = '<style>.login{padding-bottom:84px}body>footer,#app>footer,footer.muted{padding-bottom:78px!important}</style><script src="naim.js"></script><script>if (window.Naim) Naim.monter({ app: \'sijil\' });</script>';
$html = str_replace('</body>', '' . $installer . $theme . '<script src="lien-essai.js"></script><script src="invitation.js"></script><script src="basdepage.js"></script>' . $pied . $naim . '</body>', $html);
echo $html;
