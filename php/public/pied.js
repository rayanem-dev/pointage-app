/* Pied de page de Sijil : brique « basdepage » (dépôt rayanem-dev/lib), montée une fois la version de l'application connue.
   Remplace l'ancien pied de page et les anciens sélecteurs de langue / thème de l'interface (masqués par index.php). */
(function () {
  var essais = 0;
  function A() { return window.__sijil || null; }
  function pret() { var a = A(); return window.BasDePage && a && a.S.info && a.S.info.version; }
  function monter() {
    if (!pret()) { if (essais++ < 100) setTimeout(monter, 150); return; }
    BasDePage.monter({
      nom: 'Sijil',
      version: A().S.info.version,
      surVersion: function () { A().go('/nouveautes'); },
      comparer: { urlSite: 'version.json' },
      copyright: '© 2026 JawlaDev — Tous droits réservés',
      copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com/' },
      liens: [{ label: 'Confidentialité', href: '#/confidentialite', surClic: function () { A().go('/confidentialite'); } }],
      actualiser: function () { A().actualiser(); },
      cle: 'pt', // garde les choix de langue et de thème déjà faits (pt-lang, pt-theme)
      t: function (s) { return typeof tr === 'function' ? tr(s) : s; },
      surLangue: function (code) { try { A().langSave(code); } catch (e) { /* ignore */ } applyLang(code); A().render(); },
      surTheme: function () { A().applyTheme(); }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', monter); else monter();
})();
