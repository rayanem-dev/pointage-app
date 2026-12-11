/* Sijil (PHP) : service worker + bande « Installer Sijil ».
   Règle JawlaDev : tant que l'application n'est pas installée, la bande est TOUJOURS visible ; installée (mode standalone), elle disparaît.
   - Chrome / Edge / Android : bouton « Installer » (événement beforeinstallprompt).
   - Le navigateur ne propose rien (Firefox, Chrome qui a déjà refusé, Safari de bureau…) : texte de repli « Menu du navigateur → Installer l'application ».
   - iPhone / iPad : consigne Safari « Partager → Sur l'écran d'accueil » (hors Safari : ouvrir la page dans Safari).
   La croix masque la bande pour la visite en cours seulement (elle revient à la visite suivante). Nécessite HTTPS.
   Le fichier est chargé par index.php : app.html (généré) n'est pas modifié. */
(function () {
  'use strict';
  var KEY = 'pwa-install-hidden'; // sessionStorage : la croix vaut pour cette visite
  var deferred = null;
  function get(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
  function set(k, v) { try { sessionStorage.setItem(k, v); } catch (e) { /* ignore */ } }
  function snoozed() { return get(KEY) === '1'; }
  var LANG = 'fr'; try { LANG = localStorage.getItem('pt-lang') || document.documentElement.lang || 'fr'; } catch (e) { /* ignore */ } LANG = /^(ar|en)/.test(LANG) ? LANG.slice(0, 2) : 'fr';
  var T = { fr: { titre: 'Installer Sijil', sub: "Accès direct depuis votre écran d'accueil, en plein écran.", btn: 'Installer', repli: "Menu du navigateur → « Installer l'application »", ios: 'Touchez <b>Partager</b> <span aria-hidden="true">⬆️</span> puis <b>« Sur l’écran d’accueil »</b>.', iosAutre: 'Ouvrez cette page dans <b>Safari</b> pour pouvoir l’installer.', fermer: 'Fermer', region: "Installer l'application" },
    en: { titre: 'Install Sijil', sub: 'Open it straight from your home screen, full screen.', btn: 'Install', repli: 'Browser menu → “Install app”', ios: 'Tap <b>Share</b> <span aria-hidden="true">⬆️</span> then <b>“Add to Home Screen”</b>.', iosAutre: 'Open this page in <b>Safari</b> to install it.', fermer: 'Close', region: 'Install the app' },
    ar: { titre: 'تثبيت Sijil', sub: 'افتحه مباشرة من شاشتك الرئيسية وبملء الشاشة.', btn: 'تثبيت', repli: 'قائمة المتصفح ← «تثبيت التطبيق»', ios: 'اضغط <b>مشاركة</b> <span aria-hidden="true">⬆️</span> ثم <b>«إضافة إلى الشاشة الرئيسية»</b>.', iosAutre: 'افتح هذه الصفحة في <b>Safari</b> لتثبيتها.', fermer: 'إغلاق', region: 'تثبيت التطبيق' } }[LANG];

  var standalone = (window.matchMedia && (matchMedia('(display-mode: standalone)').matches || matchMedia('(display-mode: minimal-ui)').matches || matchMedia('(display-mode: fullscreen)').matches)) || window.navigator.standalone === true;
  var ua = navigator.userAgent;
  var iOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var safari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);

  // 1. Service worker (exigé par Chrome / Edge pour proposer l'installation)
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () { /* HTTPS requis */ }); });
  }
  if (standalone) return; // déjà installée : pas de bande

  var css = document.createElement('style');
  css.textContent =
    '#install-banner{display:none;position:fixed;top:0;left:0;right:0;z-index:99999;align-items:center;gap:12px;margin:8px;padding:10px 12px;border-radius:14px;color:#fff;background:linear-gradient(135deg,#16598D,#2FB5B4);box-shadow:0 2px 10px rgba(0,0,0,.18);font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}' +
    '#install-banner .install-icon{width:40px;height:40px;border-radius:10px;background:#fff;flex:none}' +
    '#install-banner .install-text{display:grid;gap:1px;flex:1;min-width:0}' +
    '#install-banner strong{font-size:1rem}' +
    '#install-banner .install-sub,#install-banner .install-ios,#install-banner .install-repli{font-size:.85rem;opacity:.95}' +
    '#install-banner .install-ios[hidden],#install-banner .install-repli[hidden],#install-banner .install-sub[hidden]{display:none}' +
    '#install-btn{flex:none;padding:9px 16px;border:0;border-radius:10px;background:#fff;color:#16598D;font:inherit;font-weight:700;cursor:pointer}' +
    '#install-btn:hover{background:#f1fafa}#install-btn[hidden]{display:none}' +
    '#install-banner .install-close{flex:none;width:32px;height:32px;border:0;border-radius:50%;background:transparent;color:#fff;font-size:1.4rem;line-height:1;opacity:.75;cursor:pointer}' +
    '#install-banner .install-close:hover{opacity:1;background:rgba(255,255,255,.18)}' +
    'body.install-on{padding-top:76px}' +
    '@media (max-width:640px){#install-banner .install-sub{display:none}body.install-on{padding-top:84px}}';
  document.head.appendChild(css);

  var banner = document.createElement('div');
  banner.id = 'install-banner';
  banner.setAttribute('role', 'region');
  banner.setAttribute('aria-label', T.region);
  banner.innerHTML =
    '<img class="install-icon" src="icon-192.png" alt="">' +
    '<div class="install-text"><strong>' + T.titre + '</strong>' +
    '<span class="install-sub">' + T.sub + '</span>' +
    '<span class="install-repli" hidden>' + T.repli + '</span>' +
    '<span class="install-ios" hidden></span></div>' +
    '<button id="install-btn" type="button" hidden>' + T.btn + '</button>' +
    '<button id="install-close" class="install-close" type="button" aria-label="' + T.fermer + '">&times;</button>';
  if (LANG === 'ar') banner.setAttribute('dir', 'rtl');
  document.body.appendChild(banner);
  var btn = document.getElementById('install-btn');
  var iosHint = banner.querySelector('.install-ios');
  var repli = banner.querySelector('.install-repli');
  var sub = banner.querySelector('.install-sub');
  function show() { if (!snoozed()) { banner.style.display = 'flex'; document.body.classList.add('install-on'); } }
  function hide() { banner.style.display = 'none'; document.body.classList.remove('install-on'); }
  // Non installée : la bande est visible d'emblée ; ce qu'elle propose dépend du navigateur.
  show();

  // 2. Chrome / Edge / Android : événement d'installation natif → bouton
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    btn.hidden = false; repli.hidden = true; iosHint.hidden = true; sub.hidden = false;
    show();
  });
  btn.addEventListener('click', function () {
    if (!deferred) return;
    deferred.prompt();
    Promise.resolve(deferred.userChoice).then(function () { deferred = null; });
  });
  window.addEventListener('appinstalled', function () { deferred = null; hide(); });

  // 3. iPhone / iPad : pas de bouton natif → consigne
  if (iOS) {
    btn.hidden = true; sub.hidden = true; iosHint.hidden = false;
    iosHint.innerHTML = safari ? T.ios : T.iosAutre;
  } else {
    // 4. Le navigateur ne propose rien (Firefox, Chrome qui a déjà refusé, Safari de bureau…) : texte de repli permanent
    setTimeout(function () { if (!deferred) { sub.hidden = true; repli.hidden = false; } }, 2500);
  }

  // 5. Fermer la bande (cette visite seulement)
  document.getElementById('install-close').addEventListener('click', function () { set(KEY, '1'); hide(); });
})();
