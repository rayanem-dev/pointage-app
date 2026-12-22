/* Sijil (PHP) : un seul petit lien discret sous la connexion, « Pas encore client ? Essayer gratuitement », vers la fiche de Sijil sur la vitrine JawlaDev
   (parcours de vente unique : le visiteur s'y enregistre, puis reçoit le lien de la démonstration). Aucun formulaire ici.
   Chargé par index.php ; app.html (généré) n'est pas modifié. Masqué dès qu'une session est ouverte. */
(function () {
  'use strict';
  var URL_ESSAI = 'https://jawladev.com/#sijil/essai';
  var T = { q: ['Pas encore client ?', 'Not a client yet?', 'لستم عميلًا بعد؟'], a: ['Essayer gratuitement', 'Try it for free', 'جرّبوه مجانًا'] };
  function lang() { var l = ''; try { l = localStorage.getItem('pt-lang') || ''; } catch (e) { /* ignore */ } return l === 'en' ? 1 : l === 'ar' ? 2 : 0; }
  function connecte() { try { return !!sessionStorage.getItem('tk'); } catch (e) { return false; } }
  var p = document.createElement('p');
  p.id = 'lien-essai'; p.hidden = true;
  p.style.cssText = 'text-align:center;margin:0 16px 90px;font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--muted,#6b7785)';
  var a = document.createElement('a'); a.href = URL_ESSAI; a.rel = 'noopener'; a.style.cssText = 'color:var(--accent,#16598D);font-weight:600';
  var q = document.createElement('span'); p.appendChild(q); p.appendChild(document.createTextNode(' ')); p.appendChild(a);
  document.body.appendChild(p);
  var vu = -1;
  function maj() {
    p.hidden = connecte(); if (p.hidden) return;
    var l = lang(); if (l === vu) return; vu = l;
    q.textContent = T.q[l]; a.textContent = T.a[l]; p.dir = l === 2 ? 'rtl' : 'ltr';
  }
  maj();
  try { new MutationObserver(maj).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['lang', 'dir'] }); } catch (e) { /* ignore */ }
  window.addEventListener('storage', maj);
})();
