// Génère naim-kb.json (racine, publié à côté de version.json) à partir de l'aide intégrée dev/help-data.json : node dev/gen-naim.js
// Lu chaque jour par l'assistant Naïm de JawlaDev (contrat : docs/CONTRAT-NAIM-KB.md du dépôt rayanem-dev/naim). Jamais recopié à la main.
// Exclus : toute entrée qui parle de l'éditeur, de la console ou du compte suprême ; le fichier ne doit contenir ni adresse e-mail (sauf les deux de contact),
// ni téléphone, ni adresse GitHub, ni jeton ou adresse interne (le test dev/naim.test.js le vérifie).
const fs = require('fs'); const path = require('path');
const racine = path.join(__dirname, '..', '..');
const aide = JSON.parse(fs.readFileSync(path.join(__dirname, 'help-data.json'), 'utf8'));
const version = JSON.parse(fs.readFileSync(path.join(racine, 'version.json'), 'utf8')).version;
const LANGUES = ['fr', 'en', 'ar'];
const BASE = 'https://sijil.jawladev.com/';
const INTERDIT = /éditeur|editeur|\beditor\b|console|suprême|supreme|المحرر|الناشر|وحدة التحكم/i;   // chapitres éditeur / console / compte suprême
const RESPONSABLE = (s) => !s.roles.includes('agent') && !s.roles.includes('client');            // sections réservées aux responsables et administrateurs
// texte brut, une idée : on borne à 1200 caractères en coupant à la dernière fin de phrase
function borne(t) {
  t = String(t).replace(/\s+/g, ' ').trim();
  if (t.length <= 1200) return t;
  const coupe = t.slice(0, 1200); const i = Math.max(coupe.lastIndexOf('. '), coupe.lastIndexOf('؟ '), coupe.lastIndexOf('! '), coupe.lastIndexOf('。'));
  return (i > 600 ? coupe.slice(0, i + 1) : coupe.slice(0, 1199) + '…').trim();
}
const passages = [];
aide.forEach((s) => s.items.forEach((it, n) => {
  if (LANGUES.some((_, l) => INTERDIT.test(it.t[l] + ' ' + it.x[l]))) return;      // une entrée « éditeur » dans une langue est retirée dans les trois
  const id = 'aide-' + s.id + '-' + (n + 1);
  LANGUES.forEach((langue, l) => passages.push({ id, langue, titre: it.t[l].trim().slice(0, 120), texte: borne(it.x[l]), url: BASE + '#/aide/' + s.id + '.' + (n + 1), audience: RESPONSABLE(s) ? 'responsable' : 'utilisateur' }));
}));
const out = { schema: 1, appli: 'sijil', version, passages };
fs.writeFileSync(path.join(racine, 'naim-kb.json'), JSON.stringify(out) + '\n');
console.log('naim-kb.json : ' + passages.length + ' passages (' + passages.length / 3 + ' par langue), version ' + version);
