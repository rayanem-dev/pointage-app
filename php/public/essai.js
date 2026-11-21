/* Sijil (PHP) : bloc « Demander un essai gratuit » sur l'écran de connexion (équivalent du formulaire de la page d'accueil de la version Google).
   Le lien « Demander mon essai gratuit » de l'application ouvre cette page avec #essai : le bloc s'ouvre alors tout seul.
   Envoi : api.php (prospectSubmit, public) → table « prospects » → console de l'éditeur (menu Prospects). Chargé par index.php ; app.html (généré) n'est pas modifié. */
(function () {
  'use strict';
  var TXT = {
    titre: ['Demander un essai gratuit', 'Request a free trial', 'طلب تجربة مجانية'],
    societe: ['Société *', 'Company *', 'الشركة *'],
    nom: ['Votre nom', 'Your name', 'اسمك'],
    email: ['E-mail *', 'E-mail *', 'البريد الإلكتروني *'],
    tel: ['Téléphone', 'Phone', 'الهاتف'],
    besoin: ["Votre besoin (nombre d'agents, sites…)", 'Your needs (number of agents, sites…)', 'احتياجك (عدد الأعوان، المواقع…)'],
    envoyer: ['Envoyer ma demande', 'Send my request', 'إرسال طلبي'],
    nomManquant: ['Indiquez le nom de votre société.', 'Enter your company name.', 'أدخل اسم شركتك.'],
    merci: ['Merci ! Votre demande est bien reçue, nous vous recontactons très vite.', 'Thank you! Your request has been received, we will get back to you very soon.', 'شكرًا! تم استلام طلبك وسنتواصل معك قريبًا جدًا.'],
    echec: ['Envoi impossible, réessayez.', 'Could not send, try again.', 'تعذّر الإرسال، أعد المحاولة.'],
    horsLigne: ['Envoi impossible pour le moment, réessayez plus tard.', 'Cannot send right now, try again later.', 'تعذّر الإرسال حاليًا، أعد المحاولة لاحقًا.'],
    usage: ['Ces informations servent uniquement à vous recontacter.', 'This information is only used to contact you back.', 'تُستخدم هذه المعلومات فقط للتواصل معك.']
  };
  function lang() { var l = ''; try { l = localStorage.getItem('pt-lang') || ''; } catch (e) { /* ignore */ } return l === 'en' ? 1 : l === 'ar' ? 2 : 0; }
  function T(k) { return TXT[k][lang()]; }
  function loggedIn() { try { return !!sessionStorage.getItem('tk'); } catch (e) { return false; } }

  var css = document.createElement('style');
  css.textContent =
    '#trial-box{max-width:520px;margin:0 auto 90px;padding:0 16px;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink,#1d2733)}' +
    '#trial-box[hidden]{display:none}' +
    '#trial-box summary{cursor:pointer;display:inline-block;padding:10px 16px;border:1px solid var(--line,#d9dfe5);border-radius:10px;background:var(--card,#fff);color:var(--accent,#16598D);font-weight:700;list-style:none}' +
    '#trial-box summary::-webkit-details-marker{display:none}' +
    '#trial-box summary::before{content:"\\25B8  "}#trial-box details[open] summary::before{content:"\\25BE  "}' +
    '#trial-form{display:grid;gap:8px;margin-top:10px;padding:14px;border:1px solid var(--line,#d9dfe5);border-radius:12px;background:var(--card,#fff)}' +
    '#trial-form input,#trial-form textarea{width:100%;padding:10px 12px;border:1px solid var(--line,#d9dfe5);border-radius:8px;background:var(--bg,#f5f3ec);color:var(--ink,#1d2733);font:inherit}' +
    '#trial-form textarea{resize:vertical}' +
    '#trial-form .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}' +
    '#trial-form button{padding:10px 16px;border:0;border-radius:8px;background:var(--accent,#16598D);color:var(--on-accent,#fff);font:inherit;font-weight:700;cursor:pointer}' +
    '#trial-form button:disabled{opacity:.6;cursor:default}' +
    '#trial-msg{min-height:1.2em;font-size:.9rem}#trial-msg.ok{color:var(--ok-fg,#14532d)}#trial-msg.err{color:var(--err-fg,#7f1d1d)}' +
    '#trial-form small{color:var(--muted,#6b7785)}';
  document.head.appendChild(css);

  var box = document.createElement('div');
  box.id = 'trial-box'; box.hidden = true;
  box.innerHTML =
    '<details id="trial"><summary id="t-titre"></summary>' +
    '<form id="trial-form" autocomplete="on">' +
    '<input id="t-societe" type="text" maxlength="80" required>' +
    '<input id="t-nom" type="text" maxlength="80">' +
    '<input id="t-email" type="email" maxlength="120" required>' +
    '<input id="t-tel" type="tel" maxlength="30">' +
    '<textarea id="t-msg" rows="3" maxlength="1000"></textarea>' +
    '<div class="hp" aria-hidden="true"><input id="t-site" type="text" tabindex="-1" autocomplete="off"></div>' +
    '<div id="trial-msg" role="status"></div>' +
    '<button id="t-send" type="submit"></button><small id="t-usage"></small>' +
    '</form></details>';
  document.body.appendChild(box);
  function $(id) { return document.getElementById(id); }

  var shownLang = -1;
  function paint() {
    var l = lang(); if (l === shownLang) return; shownLang = l;
    $('t-titre').textContent = T('titre');
    $('t-societe').placeholder = T('societe'); $('t-nom').placeholder = T('nom'); $('t-email').placeholder = T('email');
    $('t-tel').placeholder = T('tel'); $('t-msg').placeholder = T('besoin'); $('t-send').textContent = T('envoyer'); $('t-usage').textContent = T('usage');
    box.dir = l === 2 ? 'rtl' : 'ltr';
  }
  function refresh() { box.hidden = loggedIn(); if (!box.hidden) paint(); }
  refresh();
  new MutationObserver(refresh).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['lang', 'dir'] });
  window.addEventListener('storage', refresh);

  function ouvrirSiLien() { if (location.hash === '#essai' && !loggedIn()) { $('trial').open = true; box.scrollIntoView({ block: 'center' }); } }
  window.addEventListener('hashchange', ouvrirSiLien); setTimeout(ouvrirSiLien, 400);

  $('trial-form').addEventListener('submit', function (e) {
    e.preventDefault();
    var msg = $('trial-msg'); msg.className = ''; msg.textContent = '';
    var d = { societe: $('t-societe').value, nom: $('t-nom').value, email: $('t-email').value, tel: $('t-tel').value, message: $('t-msg').value, site: $('t-site').value };
    if (d.societe.trim().length < 2) { msg.className = 'err'; msg.textContent = T('nomManquant'); return; }
    var btn = $('t-send'); btn.disabled = true;
    fetch('api.php', { method: 'POST', credentials: 'same-origin', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ token: null, name: 'prospectSubmit', args: [d] }) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.ok) { msg.className = 'ok'; msg.textContent = T('merci'); e.target.reset(); }
        else { msg.className = 'err'; msg.textContent = (j && j.error) || T('echec'); } // le serveur répond en français (adresse invalide, trop de demandes…)
      })
      .catch(function () { msg.className = 'err'; msg.textContent = T('horsLigne'); })
      .then(function () { btn.disabled = false; });
  });
})();
