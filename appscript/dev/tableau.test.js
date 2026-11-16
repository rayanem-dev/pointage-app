// Tableau de bord par rôle : administrateur, responsable d'équipe, client ; agent refusé. Données fictives.
const test = require('node:test'); const assert = require('node:assert');
const { loadApp } = require('./load');
const { call, run } = loadApp();
const ok = (r) => { assert.strictEqual(r.ok, true, JSON.stringify(r)); return r.data; };
const fail = (r, msg) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (msg) assert.match(r.error, msg); };
const T = {};

test('tableau de bord : chiffres du jour, tendance, contrats, blocs selon le rôle', () => {
  run("Setup.install('admin@t.fr', 'adminpw12', 'Admin')");
  T.admin = ok(call(null, 'login', 'admin@t.fr', 'adminpw12')).token;
  run("Store.writeTable('Contrats', [{ numero: 'C-1', client: 'CLIENT A', date_debut: '2026-01-01', duree_mois: '36' }, { numero: 'C-2', client: 'CLIENT B' }]); Store.writeTable('Fonctions', [{ contrat: 'C-1', designation: 'Soudeur', libelle: '', positions: '2', delai: '100', prix_unitaire: '1000', nature: 'personne' }])");
  const today = run('Dates.today()');
  const mk = (nom, email, extra = {}) => ok(call(T.admin, 'agentCreate', { nom, email, role: 'agent', password: 'agentpw123', ...extra })).agent;
  const chef = mk('CHEF UN', 'c1@t.fr', { contrat: 'C-1', fonction: 'Soudeur' }); ok(call(T.admin, 'agentUpdate', chef.id, { role: 'chef' }));
  const a1 = mk('AGENT UN', 'a1@t.fr', { contrat: 'C-1', fonction: 'Soudeur' }); const a2 = mk('AGENT DEUX', 'a2@t.fr', { contrat: 'C-1', fonction: 'Soudeur' }); const b1 = mk('AGENT B', 'b1@t.fr', { contrat: 'C-2' });
  ok(call(T.admin, 'agentCreate', { nom: 'CLIENT A', email: 'cl@t.fr', role: 'client', contrat: 'C-1', password: 'clientpw12' }));
  ok(call(T.admin, 'pointer', { agent_id: a1.id, date: today, statut: 'T' })); ok(call(T.admin, 'pointer', { agent_id: a2.id, date: today, statut: 'R' })); ok(call(T.admin, 'pointer', { agent_id: b1.id, date: today, statut: 'ABS' }));
  const ta = ok(call(null, 'login', 'a1@t.fr', 'agentpw123')).token; ok(call(ta, 'demandeCreate', { type: 'attestation_travail' }));

  const d = ok(call(T.admin, 'tableauBord'));
  assert.deepStrictEqual([d.role, d.effectif.personnes, d.jour.T, d.jour.R, d.jour.ABS, d.jour.vide], ['admin', 4, 1, 1, 1, 1]);
  assert.strictEqual(d.tendance.length, 14); assert.deepStrictEqual([d.tendance[13].date, d.tendance[13].T, d.tendance[13].ABS], [today, 1, 1]);
  assert.deepStrictEqual(d.contrats.map((c) => c.numero), ['C-1', 'C-2']); assert.strictEqual(d.contrats[0].date_fin, '2028-12-31'); assert.strictEqual(d.contrats[0].fonctions[0].affectes, 3);
  assert.deepStrictEqual([d.demandes.en_cours, d.comptes.agents, d.comptes.responsables, d.comptes.sans_responsable, d.comptes.fiches_incompletes], [1, 3, 1, 1, 4]);
  assert.ok(Array.isArray(d.attachement.a_valider));

  const tc = ok(call(null, 'login', 'c1@t.fr', 'agentpw123')).token; const c = ok(call(tc, 'tableauBord'));
  assert.deepStrictEqual([c.role, c.effectif.personnes, c.jour.T, c.jour.R, c.jour.ABS, c.demandes.en_cours], ['chef', 3, 1, 1, 0, 1], 'le responsable ne compte que son contrat');
  assert.deepStrictEqual(c.contrats.map((x) => x.numero), ['C-1']); assert.strictEqual(c.comptes, undefined); assert.strictEqual(c.licence, undefined);

  const tk = ok(call(null, 'login', 'cl@t.fr', 'clientpw12')).token; const k = ok(call(tk, 'tableauBord'));
  assert.deepStrictEqual([k.role, k.effectif.personnes, k.jour.T, k.demandes, k.comptes, k.depots], ['client', 3, 1, undefined, undefined, undefined], 'le client ne voit ni demandes ni gestion');
  assert.deepStrictEqual(k.contrats.map((x) => x.numero), ['C-1']); assert.strictEqual(k.dernier_attachement, null);
  fail(call(ta, 'tableauBord'), /./);
});
