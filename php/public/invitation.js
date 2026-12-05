/* Lien d'invitation (?c=CODE&mdp=1) : ouvre directement « Mot de passe oublié ? » pour que le gérant choisisse son mot de passe (aucun mot de passe n'est jamais envoyé par e-mail). */
(function () {
  if (!/[?&]mdp=1(&|$)/.test(location.search)) return;
  var essais = 0;
  (function chercher() {
    var liens = document.querySelectorAll('a, button');
    for (var i = 0; i < liens.length; i++) if (/Mot de passe oublié|Forgot your password|نسيت كلمة المرور/i.test(liens[i].textContent || '')) { liens[i].click(); return; }
    if (essais++ < 40) setTimeout(chercher, 250);
  })();
})();
