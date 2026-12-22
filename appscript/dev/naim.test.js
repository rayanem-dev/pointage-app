// Contrat de naim-kb.json (assistant Naïm de JawlaDev) : format, limites, contenu interdit, cohérence avec version.json.
const test = require('node:test'); const assert = require('node:assert'); const fs = require('fs'); const path = require('path');
const racine = path.join(__dirname, '..', '..');
const kb = JSON.parse(fs.readFileSync(path.join(racine, 'naim-kb.json'), 'utf8'));
const brut = fs.readFileSync(path.join(racine, 'naim-kb.json'), 'utf8');
test('naim-kb.json : schéma, application et version identique à version.json', () => {
  assert.strictEqual(kb.schema, 1); assert.strictEqual(kb.appli, 'sijil');
  assert.strictEqual(kb.version, JSON.parse(fs.readFileSync(path.join(racine, 'version.json'), 'utf8')).version);
});
test('naim-kb.json : limites (600 passages, 400 Ko, titres 3-120, textes 40-1200)', () => {
  assert.ok(kb.passages.length > 0 && kb.passages.length <= 600); assert.ok(Buffer.byteLength(brut) <= 400 * 1024);
  for (const p of kb.passages) {
    assert.ok(['fr', 'en', 'ar'].includes(p.langue), p.id); assert.ok(['utilisateur', 'responsable'].includes(p.audience), p.id);
    assert.ok(p.titre.length >= 3 && p.titre.length <= 120, 'titre ' + p.id); assert.ok(p.texte.length >= 40 && p.texte.length <= 1200, 'texte ' + p.id + ' (' + p.texte.length + ')');
    assert.ok(/^https:\/\/sijil\.jawladev\.com\//.test(p.url), 'url ' + p.id);
  }
});
test('naim-kb.json : mêmes identifiants dans les trois langues', () => {
  const par = { fr: new Set(), en: new Set(), ar: new Set() }; for (const p of kb.passages) par[p.langue].add(p.id);
  assert.deepStrictEqual([...par.fr].sort(), [...par.en].sort()); assert.deepStrictEqual([...par.fr].sort(), [...par.ar].sort());
  assert.strictEqual(kb.passages.length, par.fr.size * 3);
});
test('naim-kb.json : rien d\'interne (éditeur, console, e-mails, téléphones, GitHub, jetons, adresses d\'API)', () => {
  assert.ok(!/éditeur|editeur|console|suprême|supreme/i.test(brut), 'chapitre éditeur / console');
  const mails = (brut.match(/[\w.+-]+@[\w-]+\.[\w.-]+/g) || []).filter((m) => !['sijil@jawladev.com', 'contact@jawladev.com'].includes(m)); assert.deepStrictEqual(mails, []);
  assert.ok(!/github|githubusercontent|raw\.git/i.test(brut), 'GitHub'); assert.ok(!/(?:\+|\b00)\d[\d .-]{7,}\d|(?<!\d)0[5-7](?:[ .-]?\d{2}){4}(?!\d)/.test(brut), 'téléphone (international ou mobile algérien)');
  assert.ok(!/jawla-admin|api\.php|token|jeton|bearer|secret|password_hash|JAWLA_ADMIN/i.test(brut.replace(/jetons?/gi, '')), 'identifiants / API internes');
  assert.ok(!/\bDA\b|\bDZD\b|€|\$\s?\d/.test(brut), 'prix');
});
