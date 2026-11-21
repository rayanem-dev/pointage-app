/**
 * Tableau de bord d'accueil, adapté au rôle : administrateur, responsable d'équipe (ou personnel du prestataire), client.
 * Tout est calculé sur les agents que l'utilisateur a le droit de voir (Agents.visibleTo) : rien de plus que ses autres écrans.
 *  - aujourd'hui : en poste, en repos, absents, non pointés (personnel) ; matériel en service ;
 *  - par fonction, et tendance des 14 derniers jours ;
 *  - effectif affecté / nécessaire par contrat, échéance du contrat ;
 *  - à traiter (responsables et administrateur) : demandes, documents à vérifier, remarques ;
 *  - administrateur seulement : comptes, fiches RH à compléter, attachement du mois précédent, licence.
 */
var Tableau = (function () {
  function compter(rows, i) {
    var c = { T: 0, R: 0, ABS: 0, vide: 0, prevuT: 0, prevuR: 0 };
    rows.forEach(function (r) { var d = r.days[i] || {}; if (d.statut === 'T' || d.statut === 'R' || d.statut === 'ABS') c[d.statut] += 1; else if (!r.demande) { c.vide += 1; if (d.prevu === 'T') c.prevuT += 1; if (d.prevu === 'R') c.prevuR += 1; } });
    return c;
  }
  function get(u) {
    if (!u || u.role === 'agent') throw httpErr_('Accès refusé', 'FORBIDDEN');
    var today = Dates.today(); var key = today.slice(0, 7); var di = Number(today.slice(8, 10)) - 1;
    var agents = Agents.visibleTo(u);
    var g = Pointage.grid(key, agents, true);
    var pers = g.rows.filter(function (r) { return r.type !== 'vehicule'; }); var vh = g.rows.filter(function (r) { return r.type === 'vehicule'; });
    var cp = compter(pers, di); var cv = compter(vh, di);
    // par fonction (personnel)
    var parF = {}; var ordre = [];
    pers.forEach(function (r) { var f = r.fonction || '—'; if (!parF[f]) { parF[f] = { fonction: f, T: 0, R: 0, ABS: 0, vide: 0, total: 0 }; ordre.push(f); } var s = (r.days[di] || {}).statut; parF[f][s === 'T' || s === 'R' || s === 'ABS' ? s : 'vide'] += 1; parF[f].total += 1; });
    // tendance : 14 derniers jours (le mois précédent est lu seulement s'il le faut)
    var prev = null; var tendance = [];
    for (var k = 13; k >= 0; k -= 1) {
      var d = Dates.addDays(today, -k); var rows; var idx = Number(d.slice(8, 10)) - 1;
      if (d.slice(0, 7) === key) rows = pers; else { prev = prev || Pointage.grid(d.slice(0, 7), agents, false).rows.filter(function (r) { return r.type !== 'vehicule'; }); rows = prev; }
      var c = compter(rows, idx); tendance.push({ date: d, T: c.T, R: c.R, ABS: c.ABS, vide: c.vide });
    }
    // contrats suivis : effectif affecté / nécessaire, échéance
    var numeros = {}; agents.forEach(function (a) { if (a.contrat) numeros[a.contrat] = true; });
    if (u.role === 'client' && u.contrat) { numeros = {}; numeros[u.contrat] = true; }
    var eff = Contrats.effectifs();
    var contrats = eff.contrats.filter(function (c) { return u.role === 'admin' || numeros[c.numero]; }).map(function (c) {
      var inf = Contrats.info(c.numero) || {}; var fin = inf.date_fin || '';
      return { numero: c.numero, client: c.client, date_fin: fin, jours_restants: fin ? Dates.diffDays(today, fin) : null,
        fonctions: c.fonctions.map(function (f) { return { libelle: f.libelle, nature: f.nature, besoin: f.besoin, affectes: f.affectes }; }),
        besoin: c.fonctions.reduce(function (t, f) { return t + (Number(f.besoin) || 0); }, 0), affectes: c.fonctions.reduce(function (t, f) { return t + f.affectes; }, 0) };
    });
    var out = { role: u.role, today: today, label: g.label, effectif: { personnes: pers.length, vehicules: vh.length }, jour: cp, vehicules: { T: cv.T, autres: vh.length - cv.T }, fonctions: ordre.map(function (f) { return parF[f]; }), tendance: tendance, contrats: contrats, rotation: eff.rotation };
    // statistiques du mois en cours (jours pointés, personnel) et jours de matériel en service
    var mT = 0; var mR = 0; var mA = 0; pers.forEach(function (r) { mT += r.mois.T; mR += r.mois.R; mA += r.mois.ABS; });
    var mV = 0; vh.forEach(function (r) { mV += r.mois.T; });
    out.mois = { label: g.label, T: mT, R: mR, ABS: mA, taux: mT + mR + mA ? Math.round(mT / (mT + mR + mA) * 100) : 0, vehT: mV };
    if (u.role === 'admin' || u.role === 'chef') {
      var L = Demandes.list(u).toHandle;
      out.demandes = { en_cours: L.filter(function (d) { return d.statut === 'en_attente' || (d.statut === 'acceptee' && !d.envoi_id); }).length, direction: L.filter(function (d) { return d.statut === 'envoyee'; }).length, a_cloturer: L.filter(function (d) { return d.a_cloturer; }).length };
      out.depots = Store.readTable('Depots').filter(function (r) { return u.role === 'admin' || r.depose_id === u.id; }).length;
      out.remarques = Remarques.countNew(u);
    }
    if (u.role === 'admin') {
      var tous = Agents.list().filter(function (a) { return a.actif === '1'; });
      var agentsP = tous.filter(function (a) { return a.role === 'agent' && a.type !== 'vehicule'; });
      var chefs = tous.filter(function (a) { return a.role === 'chef' && !a.origine; });
      var fiches = {}; Store.readTable('FichesRH').forEach(function (f) { fiches[f.agent_id] = f; });
      var suivis = Agents.isPerson ? tous.filter(function (a) { return Agents.isPerson(a) && a.type !== 'vehicule'; }) : agentsP;
      out.comptes = { agents: agentsP.length, responsables: chefs.length, vehicules: tous.filter(function (a) { return a.type === 'vehicule'; }).length,
        sans_responsable: agentsP.filter(function (a) { return !chefs.some(function (c) { return Agents.suit(c, a); }); }).length,
        fiches_incompletes: suivis.filter(function (a) { var f = fiches[a.id]; return !f || !f.date_naissance || !f.nss; }).length };
      var mp = Dates.addMonths(key, -1); var valides = Store.readTable('AttachementsValides');
      out.attachement = { mois: mp, a_valider: Contrats.contrats().filter(function (c) { return !valides.some(function (v) { return v.contrat === c.numero && v.mois === mp; }); }).map(function (c) { return c.numero; }) };
      var lic = Tenants.licence(); out.licence = lic ? { fin: lic.fin, restant: lic.restant } : null;
    }
    if (u.role === 'client') {
      var der = Store.readTable('AttachementsValides').filter(function (v) { return !u.contrat || v.contrat === u.contrat; }).sort(function (a, b) { return a.mois < b.mois ? 1 : -1; })[0];
      out.dernier_attachement = der ? { mois: der.mois, numero: der.numero, contrat: der.contrat } : null;
    }
    return out;
  }
  return { get: get };
})();
