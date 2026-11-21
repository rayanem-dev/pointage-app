// Poste « à la demande » (ex. topographe) : une seule personne, hors rotation, jamais comptée en double.
const test = require('node:test');
const assert = require('node:assert');
const { loadApp } = require('./load');
const app = loadApp(); const { call, run } = app;
const ok = (r) => { assert.strictEqual(r.ok, true, JSON.stringify(r)); return r.data; };
const TODAY = run('Dates.today()');

test('« à la demande » : effectif = postes (pas de rotation), pas de prévision, quantité = jours pointés', () => {
  run("Setup.install('admin@test.local', 'adminpw1', 'Admin')");
  const a = ok(call(null, 'login', 'admin@test.local', 'adminpw1')).token;
  ok(call(a, 'setupSave', { prestataire_nom: 'P', jours_travail: '28', jours_repos: '28', attachement_pointage: '0' }));
  ok(call(a, 'contratsSave', {
    contrats: [{ numero: 'C1', client: 'CLIENT', objet: 'Objet', ref_mois: TODAY.slice(0, 7), ref_attachement: 1 }],
    fonctions: [
      { contrat: 'C1', designation: 'Technicien', libelle: 'Technicien', positions: 2, delai: 540, prix_unitaire: 1000, qte_precedente_ref: 0, nature: 'personne' },
      { contrat: 'C1', designation: 'Topographe (à la demande)', libelle: 'Topographe', positions: 1, delai: 540, prix_unitaire: 2000, qte_precedente_ref: 0, nature: 'demande' },
    ],
  }));
  const eff = run('Contrats.effectifs()').contrats[0].fonctions;
  assert.strictEqual(eff.find((f) => f.libelle === 'Technicien').besoin, 4, '2 postes en 28/28 = 4 personnes');
  const topo = eff.find((f) => f.libelle === 'Topographe');
  assert.strictEqual(topo.besoin, 1, 'topographe : une seule personne, pas de doublement par la rotation');
  assert.strictEqual(topo.nature, 'demande');
  const ag = ok(call(a, 'agentCreate', { nom: 'TOPO UN', email: 'topo@test.local', role: 'agent', fonction: 'Topographe', contrat: 'C1', password: 'topopw12' })).agent;
  ok(call(a, 'pointer', { agent_id: ag.id, date: TODAY, statut: 'T' }));
  const g = ok(call(a, 'gridMonth', TODAY.slice(0, 7)));
  const row = g.rows.find((r) => r.id === ag.id);
  assert.strictEqual(row.demande, true); assert.strictEqual(row.prevision.etat, 'demande');
  assert.ok(row.days.every((d) => !d.prevu), 'aucune prévision de rotation pour un poste à la demande');
  const att = ok(call(a, 'attachementPreview', TODAY.slice(0, 7), 'C1'));
  const l = att.lines.find((x) => x.designation.startsWith('Topographe'));
  assert.strictEqual(l.mois, 1, 'quantité du mois = jours réellement pointés, même avec « nombre × jours du mois » activé');
  const t = ok(call(a, 'tableauBord'));
  assert.ok(t.mois && t.mois.T >= 1, 'statistiques du mois');
});
