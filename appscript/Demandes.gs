/**
 * Demandes des agents. Toutes arrivent chez le responsable d’équipe (ou l'admin pour un agent sans chef).
 * Le chef les regroupe par thème et envoie UNE SEULE demande groupée à la direction.
 */
var Demandes = (function () {
  // CFG est lu à l'appel (Apps Script charge les fichiers dans un ordre quelconque)
  // Types de demande = types intégrés (CFG) + types ajoutés par l'administrateur dans Setup → Demandes (Params : types_demande = { custom: [{ cle, label, doc }], off: [clés non proposées] }).
  var memoRaw = null; var memoCfg = null;
  function cfgTypes() {
    var raw = Params.get().types_demande || '';
    if (raw === memoRaw && memoCfg) return memoCfg;
    var o = {}; try { o = JSON.parse(raw || '{}') || {}; } catch (e) { o = {}; }
    memoRaw = raw; memoCfg = { custom: Array.isArray(o.custom) ? o.custom : [], off: Array.isArray(o.off) ? o.off : [] };
    return memoCfg;
  }
  function allTypes() { var o = {}; Object.keys(CFG.TYPES_DEMANDE).forEach(function (k) { o[k] = CFG.TYPES_DEMANDE[k]; }); cfgTypes().custom.forEach(function (c) { o[c.cle] = c.label; }); return o; }
  var T = new Proxy({}, { get: function (t, k) { return allTypes()[k]; }, ownKeys: function () { return Object.keys(allTypes()); }, getOwnPropertyDescriptor: function (t, k) { var a = allTypes(); return k in a ? { enumerable: true, configurable: true, value: a[k] } : undefined; } });

  var DECIDEES = ['acceptee', 'refusee', 'traitee'];
  function masque(t) { return CFG.TYPES_DEMANDE_MASQUES.indexOf(t) >= 0 || cfgTypes().off.indexOf(t) >= 0; } // non proposé pour une nouvelle demande (les anciennes restent lisibles et traitables)
  function byId(list) { var m = {}; list.forEach(function (x) { m[x.id] = x; }); return m; }
  // Qui traite la demande d'un agent : son responsable d’équipe actif, sinon l'admin.
  function handlerId(agent, agentsById) {
    var chef = agent && agent.chef_id && agentsById[agent.chef_id];
    if (chef && chef.actif === '1') return chef.id;
    // pas de responsable rattaché : le responsable d'équipe qui suit cet agent (même contrat, ou agents sans responsable)
    var duContrat = agent ? Object.keys(agentsById).map(function (k) { return agentsById[k]; }).filter(function (x) { return x.role === 'chef' && x.actif === '1' && !x.origine && x.id !== agent.id && Agents.suit(x, agent); })[0] : null;
    return duContrat ? duContrat.id : 'admin';
  }
  function canHandle(user, demande, agentsById) {
    if (user.role === 'admin') return true;
    return user.role === 'chef' && demande.agent_id !== user.id && Agents.suit(user, agentsById[demande.agent_id]);
  }
  var REPONSES = ['acceptee', 'refusee', 'traitee'];
  // Contexte de lecture (envois et documents) : lu une fois pour toute une liste.
  function contexte() {
    var e = {}; Store.readTable('Envois').forEach(function (x) { e[x.id] = x; });
    var dc = {}; var par = {}; Store.readTable('Documents').forEach(function (x) { dc[x.id] = x; (par[x.agent_id] = par[x.agent_id] || []).push(x); });
    return { envois: e, docs: dc, parAgent: par };
  }
  // Avancement d'une demande : reçue → transmise à la direction → réponse → clôturée (document remis). Une décision prise directement saute la transmission.
  function etapes(d, ctx) {
    var rep = REPONSES.indexOf(d.statut) >= 0; var direct = !d.envoi_id && rep && d.statut !== 'envoyee'; var env = ctx.envois[d.envoi_id];
    var out = [{ cle: 'recue', label: 'Demande reçue', date: d.date_creation, etat: 'fait' }];
    if (!direct) out.push({ cle: 'transmise', label: 'Transmise à la direction', date: env ? env.date_envoi : '', etat: d.envoi_id ? 'fait' : 'attente' });
    out.push({ cle: 'reponse', label: rep ? 'Réponse : ' + (CFG.STATUTS_DEMANDE[d.statut] || d.statut) : 'Réponse', date: rep ? d.date_traitement : '', etat: rep ? 'fait' : 'attente' });
    out.push({ cle: 'cloturee', label: 'Clôturée', date: d.date_cloture || '', etat: d.date_cloture ? 'fait' : 'attente' });
    return out;
  }
  function enrich(d, agentsById, ctx) {
    ctx = ctx || contexte();
    var a = agentsById[d.agent_id] || {};
    var o = {};
    Object.keys(d).forEach(function (k) { o[k] = d[k]; });
    o.agent_nom = a.nom || '?'; o.agent_fonction = a.fonction || ''; o.type_label = T[d.type] || d.type;
    o.reprise = reprise(d, a);
    o.cloturee = !!d.date_cloture; o.etapes = etapes(d, ctx);
    var doc = d.document_id && ctx.docs[d.document_id]; o.document = doc ? { id: doc.id, nom: doc.nom_original || doc.titre, type: doc.type, periode: doc.periode || '' } : null;
    o.a_cloturer = REPONSES.indexOf(d.statut) >= 0 && !d.date_cloture;
    if (o.a_cloturer) { o.doc_propose = docPropose(d, ctx); var mv = docVoulu(d); o.modele = Modeles.TYPES[mv] ? mv : ''; } // modele : document que Sijil sait établir lui-même (certificat, attestation, titre de congé)
    var hid = handlerId(a, agentsById); o.responsable_nom = hid === 'admin' ? '' : (agentsById[hid] || {}).nom || ''; // qui traite : le responsable d'équipe de l'agent, sinon l'administrateur
    return o;
  }
  // Titre de congé : date de reprise = fin du congé + 1 jour ; sans date de fin, départ + durée du repos de la rotation de l'agent (ex. 16/10 + 28 j = 13/11).
  // Document déjà transmis à l'agent pour cette demande (même type, déposé depuis la demande, le plus récent) : proposé tel quel à la clôture, par n'importe quel responsable, qu'il l'ait déposé lui-même ou non.
  // Type de document attendu pour une demande ; un type ajouté sans document attendu est retrouvé par son libellé (« Certificat de travail » → certificat_travail).
  function docVoulu(d) {
    var voulu = docDe(d.type);
    if (!voulu) { var lib = Format.norm(T[d.type] || ''); Object.keys(CFG.TYPES_DOC).forEach(function (k) { var l = Format.norm(CFG.TYPES_DOC[k]); if (!voulu && l && lib && (lib === l || lib.indexOf(l) >= 0)) voulu = k; }); }
    return voulu;
  }
  function docPropose(d, ctx) {
    var voulu = docVoulu(d);
    var apres = (ctx.parAgent[d.agent_id] || []).filter(function (x) { return String(x.date || '') >= String(d.date_creation || ''); }).sort(function (a, b) { return a.date < b.date ? 1 : -1; });
    if (!voulu) { var un = apres.length === 1 ? apres[0] : null; return un ? { id: un.id, nom: un.nom_original || un.titre, periode: un.periode || '', depose_par: un.depose_par || '', date: un.date || '' } : null; }
    var ok = (ctx.parAgent[d.agent_id] || []).filter(function (x) { return x.type === voulu && String(x.date || '') >= String(d.date_creation || ''); }).sort(function (a, b) { return a.date < b.date ? 1 : -1; })[0];
    return ok ? { id: ok.id, nom: ok.nom_original || ok.titre, periode: ok.periode || '', depose_par: ok.depose_par || '', date: ok.date || '' } : null;
  }
  function reprise(d, agent) {
    if (d.type !== 'titre_conge' || !d.date_debut || !Dates.isDate(d.date_debut)) return '';
    var fin = d.date_fin && Dates.isDate(d.date_fin) ? d.date_fin : '';
    if (!fin) { var repos = Number(Agents.rotationParams(agent || {}, Params.get()).jours_repos) || 0; if (!repos) return ''; fin = Dates.addDays(d.date_debut, repos - 1); }
    return Dates.addDays(fin, 1);
  }
  function sortDesc(a, b) { return a.date_creation < b.date_creation ? 1 : -1; }

  function create(user, data) {
    // Le responsable d'équipe peut créer une demande POUR un agent de son équipe (liste « Pour » du formulaire) ; la demande appartient alors à l'agent.
    var cible = user;
    if (data.agent_id && data.agent_id !== user.id) {
      var all = Agents.list(); var by = byId(all); var ag = by[data.agent_id];
      if (user.role === 'agent' || !ag || !Agents.isPerson(ag) || ag.type === 'vehicule' || ag.actif !== '1' || !canHandle(user, { agent_id: ag.id }, by)) throw httpErr_('Agent non accessible', 'FORBIDDEN');
      cible = ag;
    } else if (user.role === 'admin') throw httpErr_("L'administrateur ne fait pas de demande", 'FORBIDDEN');
    if (!T[data.type] || masque(data.type)) throw httpErr_('Type de demande invalide');
    ['date_debut', 'date_fin'].forEach(function (k) { if (data[k] && !Dates.isDate(data[k])) throw httpErr_('Date invalide'); });
    if (data.date_debut && data.date_fin && data.date_fin < data.date_debut) throw httpErr_('La date de fin précède la date de début');
    if (!Format.allow('DEM_' + Store.tenantCode() + '_' + user.id, 20, 3600)) throw httpErr_('Trop de demandes en peu de temps, réessayez plus tard');
    var d = {
      id: newId_('D'), agent_id: cible.id, type: data.type, objet: String(data.objet || '').trim().slice(0, 120) || T[data.type], message: String(data.message || '').trim().slice(0, 500),
      date_debut: data.date_debut || '', date_fin: data.date_fin || '', date_creation: new Date().toISOString(), statut: 'en_attente', envoi_id: '', reponse: '', traite_par: '', date_traitement: ''
    };
    Store.writeTable('Demandes', Store.readTable('Demandes').concat([d]));
    if (cible === user) notifyHandler(user, d); // créée par celui qui la traite : inutile de le prévenir
    return d;
  }
  // Prévient par e-mail celui qui traite la demande (responsable d’équipe de l'agent, sinon les administrateurs).
  function notifyHandler(user, d) {
    try {
      var all = Agents.list(); var byIdx = byId(all); var h = handlerId(user, byIdx);
      var dest = (h === 'admin' ? all.filter(function (a) { return a.role === 'admin' && a.actif === '1'; }) : [byIdx[h]]).filter(function (a) { return a && /^\S+@\S+\.\S+$/.test(a.email || ''); }).slice(0, 3);
      dest.forEach(function (a) {
        Mail.send({ to: a.email, replyTo: user.email || undefined, subject: 'Nouvelle demande — ' + user.nom + ' : ' + d.objet, cta: { label: 'Ouvrir les demandes', url: Mail.lien() }, societe: Params.get().prestataire_nom,
          body: 'Bonjour ' + a.nom + ',\n\n' + user.nom + (user.fonction ? ' (' + user.fonction + ')' : '') + ' a fait une demande : ' + (T[d.type] || d.type) + '\nObjet : ' + d.objet + (d.date_debut ? '\nDu ' + Dates.frDate(d.date_debut) + (d.date_fin ? ' au ' + Dates.frDate(d.date_fin) : '') : '') + (reprise(d, user) ? '\nReprise du travail prévue le ' + Dates.frDate(reprise(d, user)) : '') + (d.message ? '\n\n' + d.message : '') + '\n\nOuvrez Sijil, onglet Demandes, pour la traiter.' });
      });
    } catch (e) { Logger.log('Demande non notifiée : ' + e.message); }
  }

  // Correction d'une demande en attente (date oubliée ou erronée, mauvais type) : par l'agent lui-même ou par celui qui la traite.
  function modifier(user, id, data) {
    data = data || {};
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d) throw httpErr_('Demande introuvable');
    if (!(d.agent_id === user.id || canHandle(user, d, agentsById))) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    if (d.date_cloture) throw httpErr_('Cette demande est clôturée : annulez d’abord la clôture');
    var decidee = DECIDEES.indexOf(d.statut) >= 0 && !d.envoi_id;
    var attenteDirection = d.statut === 'envoyee'; // envoyée, la direction n'a pas encore répondu
    if (d.statut !== 'en_attente' && !((decidee || attenteDirection) && canHandle(user, d, agentsById))) throw httpErr_(attenteDirection ? 'Cette demande est déjà transmise à la direction : seul votre responsable peut la corriger' : 'La direction a répondu à cette demande : elle ne peut plus être modifiée');
    var type = data.type || d.type;
    if (!T[type] || (type !== d.type && masque(type))) throw httpErr_('Type de demande invalide');
    var debut = data.date_debut !== undefined ? data.date_debut : d.date_debut; var fin = data.date_fin !== undefined ? data.date_fin : d.date_fin;
    [debut, fin].forEach(function (x) { if (x && !Dates.isDate(x)) throw httpErr_('Date invalide'); });
    if (debut && fin && fin < debut) throw httpErr_('La date de fin précède la date de début');
    if (type !== d.type) d.objet = T[type];
    d.type = type; d.date_debut = debut || ''; d.date_fin = fin || '';
    if (data.message !== undefined) d.message = String(data.message || '').trim();
    if (decidee) {
      if (data.statut !== undefined) { if (DECIDEES.indexOf(data.statut) < 0) throw httpErr_('Statut invalide'); d.statut = data.statut; }
      if (data.reponse !== undefined) d.reponse = String(data.reponse || '').trim().slice(0, 500);
      d.traite_par = user.nom; d.date_traitement = new Date().toISOString();
    }
    Store.writeTable('Demandes', all);
    return enrich(d, agentsById);
  }

  // Annule une décision prise directement (acceptée, refusée, traitée) : la demande redevient « en attente » et peut être modifiée, transmise à la direction ou supprimée.
  function reouvrir(user, id) {
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    if (d.statut === 'en_attente') return enrich(d, agentsById);
    if (d.date_cloture) throw httpErr_('Cette demande est clôturée : annulez d’abord la clôture');
    if (d.statut !== 'envoyee' && d.envoi_id) throw httpErr_('La direction a répondu à cette demande : elle ne peut plus être annulée');
    var envoi = d.envoi_id;
    d.statut = 'en_attente'; d.reponse = ''; d.traite_par = ''; d.date_traitement = ''; d.envoi_id = '';
    Store.writeTable('Demandes', all);
    if (envoi) majEnvoi(envoi, all);
    return enrich(d, agentsById);
  }

  // Supprime une demande : l'agent retire la sienne tant qu'elle est en attente ; celui qui la traite supprime aussi une décision directe. Jamais une demande déjà transmise à la direction.
  function supprimer(user, id) {
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d) throw httpErr_('Demande introuvable');
    var handler = canHandle(user, d, agentsById);
    if (d.date_cloture && handler) throw httpErr_('Cette demande est clôturée : annulez d’abord la clôture');
    if (!(handler || (d.agent_id === user.id && d.statut === 'en_attente'))) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    if (d.statut !== 'envoyee' && d.envoi_id) throw httpErr_('La direction a répondu à cette demande : elle ne peut plus être supprimée');
    if (d.statut === 'envoyee' && !handler) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    var reste = all.filter(function (x) { return x.id !== id; });
    Store.writeTable('Demandes', reste);
    if (d.envoi_id) majEnvoi(d.envoi_id, reste);
    return { ok: true, id: id };
  }

  // Après qu'une demande quitte un envoi (retirée ou supprimée) : l'envoi est recalculé, ou supprimé s'il est vide.
  function majEnvoi(envoiId, demandes) {
    var envois = Store.readTable('Envois'); var e = envois.filter(function (x) { return x.id === envoiId; })[0]; if (!e) return;
    var items = demandes.filter(function (d) { return d.envoi_id === envoiId; });
    if (!items.length) { Store.writeTable('Envois', envois.filter(function (x) { return x.id !== envoiId; })); return; }
    e.nb = items.length; e.themes = groupBy(items).map(function (g) { return g.label + ' (' + g.items.length + ')'; }).join(', ');
    Store.writeTable('Envois', envois);
  }
  // Annule un envoi dont la direction n'a pas encore répondu : toutes ses demandes redeviennent « en attente ».
  function annulerEnvoi(user, envoiId) {
    var envois = Store.readTable('Envois'); var e = envois.filter(function (x) { return x.id === envoiId; })[0];
    if (!e || (user.role !== 'admin' && !Agents.tous(user) && e.chef_id !== user.id)) throw httpErr_('Envoi introuvable', 'FORBIDDEN');
    if (e.statut !== 'envoye') throw httpErr_('La direction a répondu à cet envoi : il ne peut plus être annulé');
    var all = Store.readTable('Demandes'); var n = 0;
    all.forEach(function (d) { if (d.envoi_id === envoiId && d.statut === 'envoyee') { d.statut = 'en_attente'; d.envoi_id = ''; n += 1; } });
    Store.writeTable('Demandes', all); Store.writeTable('Envois', envois.filter(function (x) { return x.id !== envoiId; }));
    return { ok: true, remises: n };
  }

  function groupBy(items) {
    var groups = {};
    items.forEach(function (d) { (groups[d.type] = groups[d.type] || []).push(d); });
    return Object.keys(T).filter(function (t) { return groups[t]; }).map(function (t) { return { type: t, label: T[t], items: groups[t] }; });
  }

  function list(user) {
    var agentsById = byId(Agents.list());
    var ctx = contexte(); var all = Store.readTable('Demandes').map(function (d) { return enrich(d, agentsById, ctx); });
    var mine = all.filter(function (d) { return d.agent_id === user.id; }).sort(sortDesc);
    var toHandle = user.role === 'agent' ? [] : all.filter(function (d) { return canHandle(user, d, agentsById); }).sort(sortDesc);
    var envois = [];
    if (user.role !== 'agent') {
      // Historique : l'administrateur voit tout ; un responsable voit tout envoi qui contient AU MOINS UNE demande de son équipe (même envoyé par un autre),
      // mais seulement les demandes de son équipe.
      envois = Store.readTable('Envois').map(function (e) {
        var tous = all.filter(function (d) { return d.envoi_id === e.id; });
        var items = user.role === 'admin' ? tous : tous.filter(function (d) { return canHandle(user, d, agentsById); });
        return { e: e, items: items };
      }).filter(function (x) { return user.role === 'admin' || x.items.length || x.e.chef_id === user.id; })
        .sort(function (a, b) { return a.e.date_envoi < b.e.date_envoi ? 1 : -1; }).slice(0, 40)
        .map(function (x) {
          var e = x.e; var o = {}; Object.keys(e).forEach(function (k) { o[k] = e[k]; });
          o.chef_nom = (agentsById[e.chef_id] || {}).nom || 'Administration'; o.groupes = groupBy(x.items); o.nb = x.items.length;
          o.peut_agir = user.role === 'admin' || Agents.tous(user) || e.chef_id === user.id; // annuler l'envoi / enregistrer la réponse de la direction pour tout l'envoi
          return o;
        });
    }
    var utilises = {}; all.forEach(function (d) { utilises[d.type] = 1; });
    var types = {}; Object.keys(T).forEach(function (k) { if (!masque(k) || utilises[k]) types[k] = T[k]; }); // les types retirés ne restent que s'ils servent encore
    var proposes = Object.keys(T).filter(function (k) { return !masque(k); });
    return { mine: mine, toHandle: toHandle, envois: envois, types: types, proposes: proposes, statuts: CFG.STATUTS_DEMANDE };
  }

  // Décision directe (sans passer par la direction) ou réponse individuelle.
  function repondre(user, id, statut, reponse) {
    if (['acceptee', 'refusee', 'traitee'].indexOf(statut) < 0) throw httpErr_('Statut invalide');
    var agentsById = byId(Agents.list());
    var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    d.statut = statut; d.reponse = String(reponse || '').slice(0, 500); d.traite_par = user.nom; d.date_traitement = new Date().toISOString();
    Store.writeTable('Demandes', all);
    return enrich(d, agentsById);
  }

  // « Je vous remercie de bien vouloir préparer <…> pour : » : tournure propre à chaque type de demande.
  var PHRASE = { titre_conge: 'le(s) Titre(s) de congé', attestation_travail: 'l\'(les) Attestation(s) de travail', ats: 'l\'(les) ATS', fiche_emolument: 'la (les) Fiche(s) d\'émoluments', contrat: 'la (les) Copie(s) du contrat',
    attestation_cnas: 'l\'(les) Attestation(s) CNAS', maj_cnas: 'la (les) Mise(s) à jour CNAS', attestation_emoluments: 'l\'(les) Attestation(s) d\'émoluments', prolongation_conge: 'la (les) Prolongation(s) de congé', prolongation_sejour: 'la (les) Prolongation(s) de séjour' };
  function esc(t) { return String(t == null ? '' : t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  // Message à la direction : un bloc par thème. Titre de congé : nom, date de sortie, durée (jours), date de reprise.
  // Retourne { text, html } (le texte brut sert aussi de secours à l'écran).
  function buildMessage(envoi, groups, params, chef) {
    var sig = 'Admin Sijil';
    var t = ['Bonjour,', '']; var hh = ['<p>Bonjour,</p>'];
    if (envoi.note) { t.push(envoi.note, ''); hh.push('<p>' + esc(envoi.note) + '</p>'); }
    groups.forEach(function (g) {
      var conge = g.type === 'titre_conge';
      var intro = 'Je vous remercie de bien vouloir préparer ' + (PHRASE[g.type] || (g.label + ' (' + g.items.length + ')')) + ' pour :';
      t.push(intro, ''); hh.push('<p>' + esc(intro) + '</p>');
      g.items.forEach(function (d) {
        var rep = d.reprise !== undefined ? d.reprise : reprise(d, Agents.get(d.agent_id));
        var nom = d.agent_nom + (d.agent_fonction ? ' (' + d.agent_fonction + ')' : '');
        var lignes = [];
        if (conge && d.date_debut) {
          lignes.push(['Date de sortie', Dates.frDate(d.date_debut)]);
          if (rep) lignes.push(['Durée', Dates.diffDays(d.date_debut, rep) + ' jours', true]);
          if (rep) lignes.push(['Date de reprise', Dates.frDate(rep)]);
        } else {
          if (d.date_debut && d.date_fin) { lignes.push(['Date de début', Dates.frDate(d.date_debut)]); lignes.push(['Date de fin', Dates.frDate(d.date_fin)]); lignes.push(['Durée', (Dates.diffDays(d.date_debut, d.date_fin) + 1) + ' jours', true]); }
          else if (d.date_debut) lignes.push(['À partir du', Dates.frDate(d.date_debut)]);
        }
        if (d.message) lignes.push(['Précisions', d.message]);
        t.push(nom); lignes.forEach(function (l) { t.push('    - ' + l[0] + ' : ' + l[1]); }); t.push('');
        hh.push('<p style="margin:0 0 4px"><b>' + esc(nom) + '</b></p><ul style="margin:0 0 14px">' + lignes.map(function (l) { return '<li>' + esc(l[0]) + ' : ' + (l[2] ? '<b>' + esc(l[1]) + '</b>' : esc(l[1])) + '</li>'; }).join('') + '</ul>');
      });
    });
    t.push('Cordialement,', '', sig); hh.push('<p>Cordialement,</p><p>' + esc(sig).replace(/\n/g, '<br>') + '</p>');
    return { text: t.join('\n'), html: '<div style="font-family:Arial,sans-serif;font-size:14px">' + hh.join('') + '</div>' };
  }

  // Regroupe les demandes en cours (en attente, ou déjà acceptées) (par thème) en un seul envoi à la direction.
  function envoyerDirection(user, ids, note) {
    if (user.role === 'agent') throw httpErr_('Accès refusé', 'FORBIDDEN');
    var params = Params.get();
    var agentsById = byId(Agents.list());
    var all = Store.readTable('Demandes');
    var wanted = (ids && ids.length) ? ids : null;
    var chosen = all.filter(function (d) { return (d.statut === 'en_attente' || (d.statut === 'acceptee' && !d.envoi_id)) && canHandle(user, d, agentsById) && (!wanted || wanted.indexOf(d.id) >= 0); });
    if (!chosen.length) throw httpErr_('Aucune demande à envoyer');
    var items = chosen.map(function (d) { return enrich(d, agentsById); });
    var groups = groupBy(items);
    var envoi = { id: newId_('E'), chef_id: user.id, date_envoi: new Date().toISOString(), nb: chosen.length, themes: groups.map(function (g) { return g.label + ' (' + g.items.length + ')'; }).join(', '), note: String(note || '').slice(0, 300), statut: 'envoye', reponse: '', date_reponse: '' };
    chosen.forEach(function (d) { d.statut = 'envoyee'; d.envoi_id = envoi.id; });
    Store.writeTable('Demandes', all);
    Store.writeTable('Envois', Store.readTable('Envois').concat([envoi]));
    var msg = buildMessage(envoi, groups, params, user); var text = msg.text;
    var mail = false;
    if (params.direction_email) {
      try {
        Mail.send({ to: params.direction_email, subject: 'Demande groupée — ' + (params.prestataire_nom || 'Prestataire') + ' — ' + envoi.nb + ' demande(s)', body: text, html: msg.html, societe: params.prestataire_nom });
        mail = true;
      } catch (e) { Logger.log('Envoi e-mail impossible : ' + e.message); }
    }
    return { envoi: envoi, groupes: groups.map(function (g) { return { type: g.type, label: g.label, n: g.items.length }; }), mail: mail, texte: text };
  }

  // Réponse de la direction : applique le résultat à toutes les demandes encore « envoyées ».
  function traiterEnvoi(user, envoiId, statut, reponse) {
    if (['acceptee', 'refusee', 'traitee'].indexOf(statut) < 0) throw httpErr_('Statut invalide');
    var envois = Store.readTable('Envois');
    var e = envois.filter(function (x) { return x.id === envoiId; })[0];
    if (!e || (user.role !== 'admin' && !Agents.tous(user) && e.chef_id !== user.id)) throw httpErr_('Envoi introuvable', 'FORBIDDEN');
    var all = Store.readTable('Demandes');
    var now = new Date().toISOString();
    all.forEach(function (d) {
      if (d.envoi_id === envoiId && d.statut === 'envoyee') { d.statut = statut; d.reponse = String(reponse || '').slice(0, 500); d.traite_par = user.nom; d.date_traitement = now; }
    });
    e.statut = 'traite'; e.reponse = String(reponse || '').slice(0, 500); e.date_reponse = now;
    Store.writeTable('Demandes', all); Store.writeTable('Envois', envois);
    return e;
  }
  // Enregistre la réponse de la direction pour UNE demande déjà envoyée (le responsable d'équipe répond pour les demandes de son équipe, même envoyées par un autre).
  function repondreDirection(user, id, statut, reponse) {
    if (['acceptee', 'refusee', 'traitee'].indexOf(statut) < 0) throw httpErr_('Statut invalide');
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    if (d.statut !== 'envoyee') throw httpErr_('Cette demande n’attend pas de réponse de la direction');
    var now = new Date().toISOString();
    d.statut = statut; d.reponse = String(reponse || '').slice(0, 500); d.traite_par = user.nom; d.date_traitement = now;
    Store.writeTable('Demandes', all);
    var restent = all.some(function (x) { return x.envoi_id === d.envoi_id && x.statut === 'envoyee'; });
    if (!restent) { // toutes les demandes de l'envoi ont leur réponse : l'envoi est clos
      var envois = Store.readTable('Envois'); var e = envois.filter(function (x) { return x.id === d.envoi_id; })[0];
      if (e) { e.statut = 'traite'; e.date_reponse = now; Store.writeTable('Envois', envois); }
    }
    return enrich(d, agentsById);
  }
  // Type de document attendu pour chaque type de demande (les autres demandes acceptent n'importe quel document).
  var DOC_DE = { titre_conge: 'titre_conge', attestation_travail: 'attestation_travail', fiche_emolument: 'fiche_emolument', contrat: 'contrat', attestation_cnas: 'attestation_cnas', maj_cnas: 'maj_cnas', attestation_emoluments: 'attestation_emoluments' };
  function docDe(type) { if (DOC_DE[type]) return DOC_DE[type]; var c = cfgTypes().custom.filter(function (x) { return x.cle === type; })[0]; return c && c.doc ? c.doc : ''; }
  // Documents déjà classés chez l'agent de la demande (ceux du bon type d'abord) : le responsable ou l'administrateur choisit celui à remettre.
  function documentsPour(user, id) {
    var agentsById = byId(Agents.list()); var d = Store.readTable('Demandes').filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    var voulu = docDe(d.type);
    return Store.readTable('Documents').filter(function (x) { return x.agent_id === d.agent_id; }).sort(function (a, b) { return a.date < b.date ? 1 : -1; }).map(function (x) {
      return { id: x.id, nom: x.nom_original || x.titre, type: x.type, type_label: CFG.TYPES_DOC[x.type] || x.type, periode: x.periode || '', date: x.date, correspond: !!voulu && x.type === voulu };
    }).sort(function (a, b) { return (b.correspond ? 1 : 0) - (a.correspond ? 1 : 0); });
  }
  // Clôture : la demande a reçu sa réponse ; le document (déjà dans l'espace de l'agent) lui est associé et l'agent est prévenu. Un refus peut être clôturé sans document.
  function cloturer(user, id, docId) {
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    if (d.date_cloture) throw httpErr_('Cette demande est déjà clôturée');
    if (REPONSES.indexOf(d.statut) < 0) throw httpErr_('La demande n’a pas encore reçu de réponse : elle ne peut pas être clôturée');
    if (docId) {
      var doc = Store.readTable('Documents').filter(function (x) { return x.id === docId; })[0];
      if (!doc || doc.agent_id !== d.agent_id) throw httpErr_('Document introuvable chez cet agent');
      d.document_id = docId;
    } else if (d.statut !== 'refusee') {
      var p = docPropose(d, contexte()); // sans choix : le document déjà transmis à l'agent
      if (!p) throw httpErr_('Aucun document transmis à l’agent pour cette demande : déposez-le d’abord dans l’onglet Documents');
      d.document_id = p.id;
    }
    d.date_cloture = new Date().toISOString(); d.cloture_par = user.nom;
    Store.writeTable('Demandes', all);
    try {
      var ag = agentsById[d.agent_id];
      if (ag && /^\S+@\S+\.\S+$/.test(ag.email || '')) Mail.send({ to: ag.email, replyTo: user.email || undefined, subject: 'Votre demande est clôturée — ' + (T[d.type] || d.type), cta: { label: 'Ouvrir mes demandes', url: Mail.lien() }, societe: Params.get().prestataire_nom,
        body: 'Bonjour ' + ag.nom + ',\n\nVotre demande « ' + (T[d.type] || d.type) + ' » est clôturée (' + (CFG.STATUTS_DEMANDE[d.statut] || d.statut) + ').' + (d.document_id ? '\nLe document est disponible dans votre espace Sijil, onglet « Mes documents » et sur la demande.' : '') + (d.reponse ? '\n\nRéponse : ' + d.reponse : '') });
    } catch (e) { Logger.log('Clôture non notifiée : ' + e.message); }
    return enrich(d, agentsById);
  }
  // Clôture en une fois de toutes les demandes dont le document est déjà transmis à l'agent (et des refus, sans document).
  function cloturerPretes(user) {
    var agentsById = byId(Agents.list()); var ctx = contexte(); var n = 0; var ids = [];
    Store.readTable('Demandes').forEach(function (d) { if (REPONSES.indexOf(d.statut) >= 0 && !d.date_cloture && canHandle(user, d, agentsById) && (d.statut === 'refusee' || docPropose(d, ctx))) ids.push(d.id); });
    ids.forEach(function (id) { try { cloturer(user, id, ''); n += 1; } catch (e) { Logger.log('Clôture groupée : ' + e.message); } });
    return { clotures: n };
  }
  function annulerCloture(user, id) {
    var agentsById = byId(Agents.list()); var all = Store.readTable('Demandes');
    var d = all.filter(function (x) { return x.id === id; })[0];
    if (!d || !canHandle(user, d, agentsById)) throw httpErr_('Demande non accessible', 'FORBIDDEN');
    d.date_cloture = ''; d.cloture_par = ''; d.document_id = '';
    Store.writeTable('Demandes', all);
    return enrich(d, agentsById);
  }
  function counts(user) {
    var agentsById = byId(Agents.list());
    var all = Store.readTable('Demandes');
    var mine = all.filter(function (d) { return d.agent_id === user.id; });
    return {
      total: mine.length, en_attente: mine.filter(function (d) { return d.statut === 'en_attente' || d.statut === 'envoyee'; }).length,
      a_traiter: user.role === 'agent' ? 0 : all.filter(function (d) { return (d.statut === 'en_attente' || (REPONSES.indexOf(d.statut) >= 0 && !d.date_cloture && d.envoi_id)) && canHandle(user, d, agentsById); }).length
    };
  }

  // ----- Types de demande réglables (Setup → Demandes : administrateur, ou responsable ayant accès au Setup) -----
  function typesConfig() {
    var c = cfgTypes(); var used = {}; Store.readTable('Demandes').forEach(function (d) { used[d.type] = 1; });
    return {
      builtin: Object.keys(CFG.TYPES_DEMANDE).filter(function (k) { return CFG.TYPES_DEMANDE_MASQUES.indexOf(k) < 0 || used[k]; }).map(function (k) { return { cle: k, label: CFG.TYPES_DEMANDE[k], propose: c.off.indexOf(k) < 0 && CFG.TYPES_DEMANDE_MASQUES.indexOf(k) < 0 }; }),
      custom: c.custom.map(function (x) { return { cle: x.cle, label: x.label, doc: x.doc || '', propose: c.off.indexOf(x.cle) < 0, utilise: !!used[x.cle] }; }),
      docs: CFG.TYPES_DOC
    };
  }
  function slugType(label) { return 'x_' + Format.norm(label).replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 30); }
  // o : { builtin: { cle: proposé (booléen) }, custom: [{ cle?, label, doc, propose }] }. Un type ajouté déjà utilisé ne peut pas disparaître : il est seulement retiré des nouvelles demandes.
  function typesSave(user, o) {
    o = o || {}; var old = cfgTypes(); var used = {}; Store.readTable('Demandes').forEach(function (d) { used[d.type] = 1; });
    var labels = {}; Object.keys(CFG.TYPES_DEMANDE).forEach(function (k) { labels[Format.norm(CFG.TYPES_DEMANDE[k])] = k; });
    var custom = []; var off = []; var keys = {};
    Object.keys(o.builtin || {}).forEach(function (k) { if (CFG.TYPES_DEMANDE[k] && CFG.TYPES_DEMANDE_MASQUES.indexOf(k) < 0 && o.builtin[k] === false) off.push(k); });
    (o.custom || []).forEach(function (c) {
      var label = String(c.label == null ? '' : c.label).replace(/[\u0000-\u001f]+/g, ' ').trim().slice(0, 60);
      if (label.length < 3) throw httpErr_('Nom du type de demande : 3 caractères minimum');
      var n = Format.norm(label); var cle = old.custom.some(function (x) { return x.cle === c.cle; }) ? c.cle : slugType(label);
      if (labels[n] && labels[n] !== cle) throw httpErr_('Ce type de demande existe déjà : ' + label);
      labels[n] = cle;
      var base = cle; var k = 1; while (keys[cle] || (CFG.TYPES_DEMANDE[cle] && !old.custom.some(function (x) { return x.cle === cle; }))) { k += 1; cle = base + '_' + k; }
      keys[cle] = true;
      custom.push({ cle: cle, label: label, doc: CFG.TYPES_DOC[c.doc] ? c.doc : '' });
      if (c.propose === false) off.push(cle);
    });
    if (custom.length > 20) throw httpErr_('20 types ajoutés au maximum');
    old.custom.forEach(function (x) { if (!keys[x.cle] && used[x.cle]) { custom.push({ cle: x.cle, label: x.label, doc: x.doc || '' }); off.push(x.cle); keys[x.cle] = true; } });
    Params.set({ types_demande: JSON.stringify({ custom: custom, off: off }) });
    memoRaw = null;
    return typesConfig();
  }
  return { typesConfig: typesConfig, typesSave: typesSave, modifier: modifier, reouvrir: reouvrir, supprimer: supprimer, annulerEnvoi: annulerEnvoi, repondreDirection: repondreDirection, cloturer: cloturer, cloturerPretes: cloturerPretes, annulerCloture: annulerCloture, documentsPour: documentsPour, create: create, list: list, repondre: repondre, envoyerDirection: envoyerDirection, traiterEnvoi: traiterEnvoi, counts: counts };
})();
