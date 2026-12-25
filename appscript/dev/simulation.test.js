// Moteur « Simulation » (repris de DashBoard-Infra) intégré à App.html : décalage d'une semaine, retour à la rotation, reliquat concédé.
const test = require('node:test'); const assert = require('node:assert'); const fs = require('fs'); const path = require('path'); const vm = require('vm');
const html = fs.readFileSync(path.join(__dirname, '..', 'App.html'), 'utf8');
const m = /var Simulation = \(function \(\) \{[\s\S]*?\n\}\)\(\);/.exec(html);
const ctx = {}; vm.createContext(ctx); vm.runInContext(m[0] + '\nthis.Simulation = Simulation;', ctx); const S = ctx.Simulation;
const rot = { statut: 'T', depuis: '2026-01-01', jours_travail: 14, jours_repos: 14 };
function grille(debut, n) { let g = ''; for (let i = 0; i < n; i++) { const pos = S.diff(rot.depuis, S.addDays(debut, i)) % 28; g += pos < 14 ? 'T' : 'R'; } return g; }
test('simulation : travail prolongé d\'une semaine, puis la rotation reprend', () => {
  const F = '2026-12-01', off = grille(F, 120);
  const i0 = S.prochaineReleve(off, S.diff(F, '2026-12-05')), d0 = S.addDays(F, i0), typ = off.charAt(i0);
  const m = { debut: d0, periodes: [{ type: typ, jours: 14 + 7 }], reprise: S.autre(typ) };
  assert.strictEqual(S.valider(m, rot, '2026-12-05'), '');
  const mod = S.appliquer(off, F, m, rot);
  assert.strictEqual(mod.substr(i0, 21), typ.repeat(21)); assert.strictEqual(mod.substr(i0 + 21, 14), S.autre(typ).repeat(14));
  assert.notStrictEqual(S.reliquatDetail(off, mod, F, m).net, 0, 'un décalage coûte des jours de travail ou de repos');
  assert.strictEqual(S.retour(grille(F, 120), mod, F, 28).ok, false, 'la rotation reste décalée de 7 jours');
});
test('simulation : validations', () => {
  assert.match(S.valider({ debut: '2025-01-01', periodes: [{ type: 'T', jours: 5 }], reprise: 'R' }, rot, '2026-12-05'), /avant le début/);
  assert.match(S.valider({ debut: '2026-12-10', periodes: [], reprise: 'R' }, rot, '2026-12-05'), /période/i);
  assert.match(S.valider({ debut: '2026-12-10', periodes: [{ type: 'T', jours: 5 }], reprise: 'T' }, rot, '2026-12-05'), /reprendre/);
  assert.match(S.valider({ debut: '2026-12-10', periodes: [{ type: 'T', jours: 500 }], reprise: 'R' }, rot, '2026-12-05'), /120/);
  assert.strictEqual(S.dateReprise({ debut: '2026-12-10', periodes: [{ type: 'T', jours: 5 }, { type: 'R', jours: 2 }] }), '2026-12-17');
});
