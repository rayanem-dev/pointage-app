// Sauvegarde complète en fichier (téléchargeable / restaurable) et export des agents : données fictives.
const test = require('node:test'); const assert = require('node:assert');
const { loadApp } = require('./load');
const { call, run } = loadApp();
const ok = (r) => { assert.strictEqual(r.ok, true, JSON.stringify(r)); return r.data; };
const fail = (r, msg) => { assert.strictEqual(r.ok, false, 'devait échouer'); if (msg) assert.match(r.error, msg); };
const T = {};
const lire = (r) => JSON.parse(Buffer.from(r.base64, 'base64').toString('utf8'));

test('mise en place', () => {
  run("Setup.install('admin@t.fr', 'adminpw12', 'Admin')");
  T.admin = ok(call(null, 'login', 'admin@t.fr', 'adminpw12')).token;
  T.agent = ok(call(T.admin, 'agentCreate', { nom: 'DURAND MARC', email: 'marc@t.fr', role: 'agent', password: 'marcpw1234', fonction: 'Ingénieur' })).agent.id;
  T.chef = ok(call(T.admin, 'agentCreate', { nom: 'CHEF UN', email: 'chef@t.fr', role: 'chef', password: 'chefpw1234' })).agent.id;
  T.chefTok = ok(call(null, 'login', 'chef@t.fr', 'chefpw1234')).token;
  ok(call(T.admin, 'setupSave', { prestataire_nom: 'SARL FICTIVE' }));
});

test('export des agents : administrateur seulement', () => {
  fail(call(T.chefTok, 'agentsExport'), /refusé/);
  const r = ok(call(T.admin, 'agentsExport'));
  assert.match(r.nom, /^Agents_.*\.xlsx$/);
});

test('sauvegarde : fichier JSON complet, réservé à l\'administrateur', () => {
  fail(call(T.chefTok, 'backupExport', {}), /refusé/);
  const r = ok(call(T.admin, 'backupExport', {}));
  assert.match(r.nom, /^Sauvegarde_Sijil_SARL_FICTIVE_.*\.json$/);
  const j = lire(r);
  assert.strictEqual(j.format, 'sijil-sauvegarde');
  assert.ok(j.tables.Agents.some((a) => a.nom === 'DURAND MARC'));
  assert.ok(!('Clients' in j.tables) && !('Depots' in j.tables));
  T.fichier = r;
});

test('restauration depuis un fichier : confirmation, validation, retour à l\'état sauvegardé', () => {
  ok(call(T.admin, 'setupSave', { prestataire_nom: 'MODIFIE' }));
  ok(call(T.admin, 'agentCreate', { nom: 'AJOUTE APRES', email: 'apres@t.fr', role: 'agent', password: 'apres12345' }));
  fail(call(T.admin, 'backupImport', { base64: T.fichier.base64, confirm: 'oui' }), /RESTAURER/);
  fail(call(T.admin, 'backupImport', { base64: Buffer.from('pas du json').toString('base64'), confirm: 'RESTAURER' }), /sauvegarde de Sijil/);
  fail(call(T.admin, 'backupImport', { base64: Buffer.from(JSON.stringify({ format: 'autre', tables: {} })).toString('base64'), confirm: 'RESTAURER' }), /sauvegarde de Sijil/);
  const sansAdmin = lire(T.fichier); sansAdmin.tables.Agents = sansAdmin.tables.Agents.filter((a) => a.role !== 'admin');
  fail(call(T.admin, 'backupImport', { base64: Buffer.from(JSON.stringify(sansAdmin)).toString('base64'), confirm: 'RESTAURER' }), /aucun administrateur/);
  fail(call(T.chefTok, 'backupImport', { base64: T.fichier.base64, confirm: 'RESTAURER' }), /refusé/);
  const r = ok(call(T.admin, 'backupImport', { base64: T.fichier.base64, confirm: 'RESTAURER' }));
  assert.ok(r.tables >= 5 && /avant restauration/.test(r.securite), JSON.stringify(r));
  assert.strictEqual(run('Params.get().prestataire_nom'), 'SARL FICTIVE');
  assert.ok(!run("Agents.list()").some((a) => a.nom === 'AJOUTE APRES'));
  assert.ok(run("Agents.list()").some((a) => a.nom === 'DURAND MARC'));
  T.admin = ok(call(null, 'login', 'admin@t.fr', 'adminpw12')).token; // mêmes comptes et mots de passe qu'avant
});

test('pointage : restauré jour par jour', () => {
  const mois = run('Dates.today()').slice(0, 7); const d = mois + '-03';
  ok(call(T.admin, 'pointer', { agent_id: T.agent, date: d, statut: 'T' }));
  const f = ok(call(T.admin, 'backupExport', {}));
  assert.ok(lire(f).pointage.some((p) => p.agent_id === T.agent && p.jour === d && p.statut === 'T'));
  ok(call(T.admin, 'pointer', { agent_id: T.agent, date: d, statut: 'ABS' }));
  ok(call(T.admin, 'backupImport', { base64: f.base64, confirm: 'RESTAURER' }));
  assert.ok(lire(ok(call(T.admin, 'backupExport', {}))).pointage.some((p) => p.agent_id === T.agent && p.jour === d && p.statut === 'T'));
});
