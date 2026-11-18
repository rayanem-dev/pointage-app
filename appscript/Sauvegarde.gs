/**
 * Sauvegarde complète téléchargeable et restaurable depuis un fichier (administrateur), identique sur les versions Apps Script et PHP / MySQL :
 * un seul fichier .json « sijil-sauvegarde » qui contient toutes les données de la société (tables, pointage jour par jour) et, au choix, les documents et logos.
 *  - exporter : construit le fichier (les mots de passe y sont, chiffrés : il faut le garder en lieu sûr) ;
 *  - importer : vérifie le fichier, fait d'abord une sauvegarde de sécurité de l'état actuel, puis remplace les données par celles du fichier.
 * Un fichier produit par une version se restaure dans l'autre (les identifiants sont les mêmes ; les documents sont recréés quand le fichier les contient ; les mots de passe créés sous PHP ne sont pas lisibles ici : les comptes gardent alors leur mot de passe actuel).
 */
var Sauvegarde = (function () {
  var FORMAT = 'sijil-sauvegarde'; var SCHEMA = 1; var MAX_DOCS = 20 * 1024 * 1024; var MAX_FICHIER = 40 * 1024 * 1024;
  var EXCLUES = ['Clients', 'Prospects', 'Depots']; // annuaire et demandes d'essai (communs), documents en attente de vérification (provisoires)
  var LOGOS = ['logo_prestataire_id', 'logo_client_id'];
  function tablesSauvegardees() { return Object.keys(CFG.TABLES).filter(function (t) { return EXCLUES.indexOf(t) < 0; }); }

  function lignesPointage() {
    var months = Pointage.loadAllMonths().months; var out = [];
    Object.keys(months).sort().forEach(function (k) {
      Object.keys(months[k]).forEach(function (id) { (months[k][id] || []).forEach(function (s, i) { if (s) out.push({ agent_id: id, jour: k + '-' + (i < 9 ? '0' : '') + (i + 1), statut: s }); }); });
    });
    return out;
  }
  function exporter(user, o) {
    o = o || {}; var avecDocs = o.documents === true || o.documents === '1';
    var tables = {}; tablesSauvegardees().forEach(function (t) { tables[t] = Store.readTable(t); });
    var out = { format: FORMAT, schema: SCHEMA, source: 'appscript', version: CFG.VERSION, cree_le: new Date().toISOString(), societe: Params.get().prestataire_nom || '', code: Store.tenantCode(), tables: tables, pointage: lignesPointage(), fichiers: [] };
    var omis = 0; var total = 0;
    if (avecDocs) {
      var ids = {}; (tables.Documents || []).forEach(function (d) { if (d.file_id) ids[d.file_id] = 1; });
      LOGOS.forEach(function (k) { var v = (tables.Params || []).filter(function (p) { return p.cle === k; })[0]; if (v && v.valeur) ids[v.valeur] = 1; });
      Object.keys(ids).forEach(function (id) {
        var f = Documents.lireFichier(id); if (!f) { omis += 1; return; }
        if (total + f.bytes.length > MAX_DOCS) { omis += 1; return; }
        total += f.bytes.length; out.fichiers.push({ id: id, nom: f.nom, mime: f.mime, base64: Utilities.base64Encode(f.bytes) });
      });
    }
    var json = JSON.stringify(out);
    var stamp = new Date().toISOString().slice(0, 10);
    var nom = 'Sauvegarde_Sijil_' + String(out.societe || 'societe').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 30) + '_' + stamp + (avecDocs ? '_avec_documents' : '') + '.json';
    return { nom: nom, mime: 'application/json', base64: Utilities.base64Encode(Utilities.newBlob(json).getBytes()), resume: { agents: tables.Agents.length, pointage: out.pointage.length, documents: tables.Documents.length, fichiers: out.fichiers.length, fichiers_omis: omis, octets: json.length } };
  }

  function normaliser(name, rows) {
    var cols = CFG.TABLES[name];
    return (rows || []).map(function (r) { var o = {}; cols.forEach(function (c) { o[c] = r && r[c] != null ? String(r[c]) : ''; }); return o; });
  }
  function lire(o) {
    if (String(o.confirm || '') !== 'RESTAURER') throw httpErr_('Confirmation incorrecte : tapez RESTAURER');
    if (!o.base64) throw httpErr_('Fichier manquant');
    var bytes = Utilities.base64Decode(o.base64); Demo.checkUpload(bytes.length);
    if (!bytes.length) throw httpErr_('Fichier vide');
    if (bytes.length > MAX_FICHIER) throw httpErr_('Fichier trop volumineux (40 Mo maximum)');
    var j; try { j = JSON.parse(Utilities.newBlob(bytes).getDataAsString('UTF-8')); } catch (e) { throw httpErr_("Ce fichier n'est pas une sauvegarde de Sijil (JSON illisible)"); }
    if (!j || j.format !== FORMAT || !j.tables || typeof j.tables !== 'object') throw httpErr_("Ce fichier n'est pas une sauvegarde de Sijil");
    if (Number(j.schema) > SCHEMA) throw httpErr_('Sauvegarde faite par une version plus récente de Sijil : mettez l\'application à jour avant de la restaurer');
    var agents = normaliser('Agents', j.tables.Agents);
    if (!agents.some(function (a) { return a.role === 'admin' && a.actif === '1' && a.password_hash; })) throw httpErr_('Sauvegarde refusée : elle ne contient aucun administrateur actif (vous ne pourriez plus vous connecter)');
    return j;
  }
  // Un fichier de la sauvegarde est-il encore présent (restauration sur place, sans les documents dans le fichier) ?
  function importer(user, o) {
    o = o || {}; var j = lire(o);
    var securite = Setup.backup(user, 'avant restauration'); // état actuel mis de côté, restaurable
    // Mots de passe : Apps Script ne sait pas lire ceux de la version PHP (bcrypt) ; on garde alors ceux d'ici (même compte), ou ceux de l'administrateur qui restaure.
    var actuels = Store.readTable('Agents'); var moi = actuels.filter(function (a) { return a.id === user.id; })[0] || {};
    j.tables.Agents = (j.tables.Agents || []).map(function (a) {
      if (String(a.password_hash || '').charAt(0) !== '$') return a;
      var cur = actuels.filter(function (x) { return x.id === a.id || (x.email && x.email === a.email); })[0] || (a.role === 'admin' ? moi : null);
      var o = {}; Object.keys(a).forEach(function (k) { o[k] = a[k]; });
      o.password_hash = cur ? cur.password_hash || '' : ''; o.salt = cur ? cur.salt || '' : '';
      return o;
    });
    var carte = {}; var recrees = 0;
    var parId = {}; normaliser('Agents', j.tables.Agents).forEach(function (a) { parId[a.id] = a; });
    var docs = normaliser('Documents', j.tables.Documents); var parFichier = {}; docs.forEach(function (d) { if (d.file_id) parFichier[d.file_id] = d; });
    (j.fichiers || []).forEach(function (f) {
      try {
        var bytes = Utilities.base64Decode(String(f.base64 || '')); var d = parFichier[f.id]; var logo = null;
        if (d && parId[d.agent_id]) carte[f.id] = Documents.recreerFichier(parId[d.agent_id], f.nom, f.mime, bytes);
        else { LOGOS.forEach(function (k) { var p = normaliser('Params', j.tables.Params).filter(function (x) { return x.cle === k && x.valeur === f.id; })[0]; if (p) logo = k; }); if (logo) carte[f.id] = Params.recreerLogo(logo, f.mime, bytes); }
        if (carte[f.id]) recrees += 1;
      } catch (e) { Logger.log('Fichier non restauré : ' + e.message); }
    });
    var sansFichier = 0;
    var docsOk = docs.filter(function (d) { if (carte[d.file_id]) { d.file_id = carte[d.file_id]; return true; } if (d.file_id && Documents.fichierExiste(d.file_id)) return true; sansFichier += 1; return false; });
    var n = 0;
    tablesSauvegardees().forEach(function (t) {
      if (!j.tables[t]) return;
      var rows = t === 'Documents' ? docsOk : normaliser(t, j.tables[t]);
      if (t === 'Params') rows.forEach(function (p) { if (LOGOS.indexOf(p.cle) >= 0 && carte[p.valeur]) p.valeur = carte[p.valeur]; });
      Store.writeTable(t, rows); n += 1;
    });
    Store.reset();
    // pointage : les onglets de mois sont reconstruits d'après les lignes du fichier
    Store.listTabs().filter(Dates.isMonthKey).forEach(Store.deleteTab);
    var agents = Agents.list(); var params = Params.get(); var months = {}; var lignes = 0;
    (j.pointage || []).forEach(function (r) {
      if (!Dates.isDate(r.jour) || ['T', 'R', 'ABS'].indexOf(r.statut) < 0 || !parId[r.agent_id]) return;
      var k = r.jour.slice(0, 7); months[k] = months[k] || {}; months[k][r.agent_id] = months[k][r.agent_id] || Array(31).fill('');
      months[k][r.agent_id][Number(r.jour.slice(8, 10)) - 1] = r.statut; lignes += 1;
    });
    var keys = Object.keys(months).sort();
    if (keys.length) { Pointage.writeMonths(months, agents, keys, params); Pointage.writeGlobal(months, agents, params); }
    Store.reset();
    return { tables: n, pointage: lignes, fichiers: recrees, documents_sans_fichier: sansFichier, securite: securite.nom, source: j.source || '', version: j.version || '', cree_le: j.cree_le || '' };
  }
  return { exporter: exporter, importer: importer, FORMAT: FORMAT };
})();
