// nouveautes.json : notes de version publiques (lues par la vitrine), générées à partir du journal des versions.
const test = require('node:test'); const assert = require('node:assert');
const fs = require('fs'); const path = require('path');
const ROOT = path.join(__dirname, '..', '..');
const nouv = () => JSON.parse(fs.readFileSync(path.join(ROOT, 'nouveautes.json'), 'utf8'));
const version = () => JSON.parse(fs.readFileSync(path.join(ROOT, 'version.json'), 'utf8')).version;

test('nouveautes.json : la première version est celle de version.json, 10 à 20 versions, la plus récente en premier', () => {
  const n = nouv().versions; assert.strictEqual(n[0].version, version(), 'relancer node dev/gen-nouveautes.js');
  assert.ok(n.length >= 10 && n.length <= 20);
  for (let i = 1; i < n.length; i += 1) assert.ok(n[i - 1].date >= n[i].date, 'dates décroissantes');
});
test('nouveautes.json : forme exacte, une ou deux phrases courtes en français, anglais et arabe', () => {
  for (const v of nouv().versions) {
    assert.deepStrictEqual(Object.keys(v), ['version', 'date', 'fr', 'en', 'ar']); assert.match(v.date, /^\d{4}-\d{2}-\d{2}$/);
    for (const l of ['fr', 'en', 'ar']) { assert.ok(v[l].length >= 1 && v[l].length <= 2, v.version + ' ' + l); v[l].forEach((s) => assert.ok(s.trim() && s.length <= 260)); }
    v.ar.forEach((s) => assert.match(s, /[؀-ۿ]/, 'arabe'));
  }
});
test('nouveautes.json : rien de technique ni d\'interne (serveur, base de données, administration de la plateforme)', () => {
  const txt = JSON.stringify(nouv());
  assert.ok(!/sécurité|security|serveur|server|base de données|database|MySQL|PHP|Apps Script|console|éditeur|publisher|licen[cs]e|token|jeton|hash|mot de passe|API|HMAC|\.htaccess/i.test(txt), 'contenu interne ou technique');
});
test('nouveautes.json : à jour avec le journal des versions (mêmes dates et même ordre)', () => {
  const vm = require('vm'); const ctx = vm.createContext({}); vm.runInContext(fs.readFileSync(path.join(__dirname, '..', 'Changelog.gs'), 'utf8'), ctx);
  const CH = vm.runInContext('CHANGELOG', ctx); const n = nouv().versions;
  n.forEach((v, i) => { assert.strictEqual(v.version, CH[i].v); assert.strictEqual(v.date, CH[i].date); });
});
