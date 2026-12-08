// Génère nouveautes.json (racine, publié à côté de version.json) : notes de version publiques lues par la vitrine jawladev.com.
//   {"versions":[{"version","date","fr":[…],"en":[…],"ar":[…]}]} : la plus récente d'abord, 15 versions au plus ; la première = version.json.
// Les dates et l'ordre viennent du journal des versions (Changelog.gs) ; les phrases courtes pour un client (sans détail technique) sont dans dev/nouveautes-data.json.
// Une nouvelle version sans phrase dans nouveautes-data.json fait échouer la génération : ajoutez-y 1 ou 2 phrases en français, anglais et arabe.
// Usage : node dev/gen-nouveautes.js
const fs = require('fs'); const path = require('path'); const vm = require('vm');
const DIR = path.join(__dirname, '..'); const MAX = 15;
const ctx = vm.createContext({}); vm.runInContext(fs.readFileSync(path.join(DIR, 'Changelog.gs'), 'utf8'), ctx);
const CH = vm.runInContext('CHANGELOG', ctx);
const data = JSON.parse(fs.readFileSync(path.join(__dirname, 'nouveautes-data.json'), 'utf8'));
const versions = CH.slice(0, MAX).map((v) => {
  const d = data[v.v];
  if (!d || !['fr', 'en', 'ar'].every((l) => Array.isArray(d[l]) && d[l].length >= 1 && d[l].length <= 2 && d[l].every((s) => typeof s === 'string' && s.trim() && s.length <= 260))) throw new Error('nouveautes-data.json : phrases (1 ou 2, fr / en / ar) manquantes ou trop longues pour la version ' + v.v);
  return { version: v.v, date: v.date, fr: d.fr, en: d.en, ar: d.ar };
});
fs.writeFileSync(path.join(DIR, '..', 'nouveautes.json'), JSON.stringify({ versions }, null, 1) + '\n');
console.log('nouveautes.json : ' + versions.length + ' versions, la plus récente ' + versions[0].version);
