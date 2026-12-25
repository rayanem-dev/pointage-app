<?php
/** Dispatcher RPC (équivalent de Main.gs) : contrôle des droits puis appel du module. */
final class Rpc {
    const LECTURE_OK = ['logout', 'passwordOwn', 'documentsLus', 'passwordReset', 'resume', 'forget'];
    const STAFF = ['chef', 'admin']; const WORKERS = ['agent', 'chef', 'admin']; const VIEWERS = ['chef', 'admin', 'client'];
    private static function monthOrNow($m): string { return Dates::isMonthKey($m) ? $m : substr(Dates::today(), 0, 7); }
    private static function clientScope(array $u, $numero): void { if ($u['role'] === 'client' && $u['contrat'] !== '' && $u['contrat'] !== $numero) throw httpErr('Contrat non autorisé', 'FORBIDDEN'); }
    private static function inScope(array $u, $agentId): bool { foreach (Agents::visibleTo($u) as $a) if ($a['id'] === $agentId) return true; return false; }
    private static function facturationOk(): void { if ((Params::get()['facturation'] ?? '1') === '0') throw httpErr("Le module Facturation est désactivé (Setup → Contrat, par l'administrateur).", 'FORBIDDEN'); }
    // Accès du responsable d'équipe à l'attachement et à la facture : réglage global du Setup (« individuel » = case de sa fiche Agent).
    private static function chefExportsOk(array $u): bool { $m = Params::get()['chef_exports'] ?? 'individuel'; if (!empty($u['origine']) || $m === 'individuel') return ($u['acces_exports'] ?? '') === '1'; return $m === 'tous'; }
    private static function exportsOk(array $u): void { if ($u['role'] === 'chef' && !self::chefExportsOk($u)) throw httpErr("Accès aux exports non accordé (demandez-le à l'administrateur)", 'FORBIDDEN'); }
    private static function nonDispo(string $quoi): Closure { return function () use ($quoi) { throw httpErr($quoi . " : pas encore disponible dans la version PHP / MySQL"); }; }
    private static function filtrerType(array $list, bool $personnesSeules): array { return array_values(array_filter($list, fn($x) => !$personnesSeules || $x['type'] !== 'vehicule')); }

    /** Fonction de la version Apps Script pas encore portée en PHP. */
    public static function handlers(): array {
        static $H = null; if ($H) return $H;
        $S = self::STAFF; $W = self::WORKERS; $V = self::VIEWERS; $A = ['admin'];
        return $H = [
            // ----- public -----
            // Avec plusieurs sociétés : sans code, aucune information sur une société ; avec un code, le nom de la société pour l'écran de connexion.
            'appInfo' => ['pub' => true, 'fn' => function ($u, $a) {
                $multi = Tenants::multi(); $base = ['multi' => $multi, 'version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT'], 'shell' => Mail::shell(), 'demo' => $multi && Demo::available(), 'solo' => $multi && SoloAcces::actif()];
                if ($multi && empty($a[0])) return $base + ['installed' => true, 'prestataire' => ''];
                Tenants::use($a[0] ?? ''); $p = Params::get();
                return $base + ['installed' => Setup::hasAdmin(), 'prestataire' => $p['prestataire_nom'], 'code' => Tenants::code()];
            }],
            // Sijil Solo : où est enregistrée cette adresse ? (entreprise active, conflit, entreprises inactives, ou solo) ; limité par IP.
            'emailResoudre' => ['pub' => true, 'fn' => fn($u, $a) => EmailEspaces::appelPublic($a[0] ?? '')],
            'soloReglage' => ['roles' => ['admin'], 'fn' => fn($u) => SoloAcces::reglage($u)],
            'soloReglageSave' => ['roles' => ['admin'], 'fn' => fn($u, $a) => SoloAcces::definir($u, $a[0] ?? false)],
            'soloGoogleDebut' => ['pub' => true, 'fn' => fn() => SoloGoogle::debut()],
            'soloGoogle' => ['pub' => true, 'fn' => fn($u, $a) => SoloGoogle::connexion($a[0] ?? '', $a[1] ?? '')],
            'soloGoogleSave' => ['roles' => ['admin'], 'fn' => fn($u, $a) => SoloGoogle::enregistrer($u, $a[0] ?? '')],
            'soloLien' => ['pub' => true, 'fn' => fn($u, $a) => SoloAcces::demander($a[0] ?? '')],
            'soloConnexion' => ['pub' => true, 'fn' => fn($u, $a) => SoloEspace::connexionMotDePasse($a[0] ?? '', $a[1] ?? '')],
            'soloMotDePasseSave' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u, $a, $token) => SoloEspace::motDePasseEnregistrer($u, $a[0] ?? '', $a[1] ?? '', $token)],
            'soloDemo' => ['pub' => true, 'fn' => fn() => SoloAcces::demo()],
            'soloVerifier' => ['pub' => true, 'fn' => fn($u, $a) => SoloAcces::verifier($a[0] ?? '')],
            // ----- Sijil Solo : espace d'une personne seule (rôle « solo », session propre ; aucun appel d'entreprise ne lui est ouvert) -----
            'soloMoi' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u) => Auto::opportuniste() ?? SoloEspace::moi($u)],
            'soloProfilSave' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::profilEnregistrer($u, $a[0] ?? [])],
            'soloRotationSave' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::rotationEnregistrer($u, $a[0] ?? [])],
            'soloCalendrier' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u, $a) => SoloEspace::calendrier($u, $a[0] ?? '')],
            'soloAgenda' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u) => SoloEspace::agenda($u)],
            'soloJourSave' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::jourEnregistrer($u, $a[0] ?? [])],
            'soloSimulation' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u) => SoloEspace::simulation($u)],
            'soloSimAppliquer' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::simulationAppliquer($u, $a[0] ?? [])],
            'soloSimAnnuler' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u) => SoloEspace::simulationAnnuler($u)],
            'soloEvenementSave' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::evenementEnregistrer($u, $a[0] ?? [])],
            'soloEvenementDelete' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::evenementSupprimer($u, $a[0] ?? '')],
            'soloCongeSave' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::congeEnregistrer($u, $a[0] ?? [])],
            'soloCongeDelete' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::congeSupprimer($u, $a[0] ?? '')],
            'soloExport' => ['roles' => ['solo'], 'solo' => true, 'fn' => fn($u) => SoloEspace::exporter(SoloEspace::moi($u))],
            'soloSupprimer' => ['roles' => ['solo'], 'solo' => true, 'write' => true, 'fn' => fn($u, $a) => SoloEspace::supprimer($u, $a[0] ?? '')],
            // NB : ces quatre appels ne sont volontairement pas « write » : le verrou d'écriture annule en cas d'erreur, ce qui effacerait aussi les compteurs d'essais (cache).
            // Sijil Solo : récupérer son espace personnel une fois rattaché à une entreprise (code reçu par e-mail), et passage d'un compte solo au payant (éditeur)
            'soloTransfertEtat' => ['roles' => ['agent', 'chef', 'admin'], 'fn' => fn($u) => SoloTransfert::etat($u)],
            'soloTransfertDemander' => ['roles' => ['agent', 'chef', 'admin'], 'fn' => fn($u) => SoloTransfert::demander($u)],
            'soloTransfertAccepter' => ['roles' => ['agent', 'chef', 'admin'], 'fn' => fn($u, $a) => SoloTransfert::accepter($u, $a[0] ?? [])],
            'soloConvertir' => ['roles' => ['admin'], 'write' => true, 'fn' => fn($u, $a) => SoloTransfert::convertir($u, $a[0] ?? [])],
            'entrepriseDetecter' => ['pub' => true, 'fn' => fn($u, $a) => Tenants::multi() ? Tenants::detecter($a[0] ?? '') : null],
            'charte' => ['pub' => true, 'fn' => function () { $c = $GLOBALS['SIJIL_GEN']['charte']; return ['editeur' => CFG()['EDITEUR'], 'copyright' => CFG()['COPYRIGHT'], 'maj' => $c['maj'], 'sections' => $c['sections']]; }],
            'changelog' => ['pub' => true, 'fn' => fn() => ['version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT'], 'versions' => Changelog::view(false)]],
            'changelogMoi' => ['roles' => ['agent', 'chef', 'admin', 'client'], 'fn' => fn($u) => ['version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT'], 'versions' => Changelog::view(($u['role'] === 'admin' || $u['role'] === 'chef') ? 'staff' : 'tous')]],
            'login' => ['pub' => true, 'fn' => fn($u, $a) => Auth::login($a[0] ?? '', $a[1] ?? '', $a[2] ?? '', $a[3] ?? false)],
            'resume' => ['pub' => true, 'fn' => fn($u, $a) => Auth::resume($a[0] ?? '')],
            'forget' => ['pub' => true, 'fn' => fn($u, $a) => Auth::forget($a[0] ?? '')],
            'passwordForgot' => ['pub' => true, 'fn' => fn($u, $a) => Auth::forgot($a[0] ?? '', $a[1] ?? '')],
            'passwordReset' => ['pub' => true, 'write' => true, 'fn' => fn($u, $a) => Auth::resetPassword($a[0] ?? '', $a[1] ?? '', $a[2] ?? '', $a[3] ?? '')],
            // ----- tout utilisateur connecté -----
            'logout' => ['solo' => true, 'fn' => function ($u, $a, $token) { Auth::logout($token); SoloEspace::deconnecter($token); return true; }],
            'me' => ['fn' => fn($u) => Auto::opportuniste() ?? ['owner' => Tenants::isOwner($u), 'code' => Tenants::code(), 'espace' => Sauvegarde::espace(), 'user' => Agents::publicAgent($u), 'canSetup' => Auth::canSetup($u), 'params' => Params::pub(Params::get()), 'rotations' => CFG()['ROTATIONS'], 'demo' => Demo::info($u), 'licence' => Tenants::licence(), 'photo' => Profil::photo($u['id'])]],
            'remarqueAdd' => ['roles' => ['client', 'agent'], 'write' => true, 'fn' => fn($u, $a) => Remarques::add($u, $a[0] ?? [])],
            'remarqueTraiter' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Remarques::traiter($u, $a[0] ?? '', $a[1] ?? [])],
            'badges' => ['fn' => fn($u) => ['now' => nowIso(), 'documents' => Documents::nouveaux($u), 'demandes' => $u['role'] === 'agent' ? 0 : Demandes::counts($u)['a_traiter'], 'remarques' => Remarques::countNew($u)]],
            'documentsLus' => ['roles' => $W, 'write' => true, 'fn' => fn($u) => Documents::marquerLus($u)],
            'params' => ['fn' => fn() => Params::pub(Params::get())],
            'passwordOwn' => ['write' => true, 'fn' => function ($u, $a) { Agents::changeOwnPassword($u, $a[0] ?? '', $a[1] ?? ''); return true; }],
            'tableauBord' => ['roles' => ['admin', 'chef', 'client'], 'fn' => fn($u, $a) => Tableau::get($u)],
            'overview' => ['roles' => $W, 'fn' => function ($u, $a) {
                $key = self::monthOrNow($a[0] ?? null); $ov = Pointage::overview($u); $g = Pointage::grid($key, [$u]);
                $chef = $u['chef_id'] !== '' ? Agents::get($u['chef_id']) : null; $p = Params::get(); $rp = Agents::rotationParams($u, $p);
                return ['agent' => Agents::publicAgent($u), 'chef' => $chef ? ['id' => $chef['id'], 'nom' => $chef['nom']] : null, 'cumul' => $ov['cumul'], 'mois' => $ov['mois'], 'cycle' => $ov['cycle'], 'aujourdhui' => $ov['aujourdhui'], 'soldeChange' => $ov['soldeChange'], 'contrat' => Contrats::info($u['contrat']), 'today' => $ov['today'],
                    'month' => $key, 'nd' => $g['nd'], 'label' => $g['label'], 'grid' => $g['rows'][0] ?? null, 'rotation' => ['travail' => (int)$rp['jours_travail'], 'repos' => (int)$rp['jours_repos']], 'demandes' => Demandes::counts($u), 'documents' => Documents::count($u['id'])];
            }],
            'gridPeriod' => ['roles' => array_merge($V, ['agent']), 'fn' => function ($u, $a) {
                $list = Agents::visibleTo($u); if (!empty($a[2])) $list = array_values(array_filter($list, fn($x) => $x['contrat'] === $a[2]));
                $tl = Pointage::timeline(self::monthOrNow($a[0] ?? null), $a[1] ?? 1, $list, ($a[3] ?? true) !== false);
                $tl['remarques'] = Remarques::between($u, $tl['from'], $tl['to']); return $tl;
            }],
            'gridMonth' => ['roles' => array_merge($V, ['agent']), 'fn' => function ($u, $a) {
                $list = Agents::visibleTo($u); if (!empty($a[1])) $list = array_values(array_filter($list, fn($x) => $x['contrat'] === $a[1]));
                $g = Pointage::grid(self::monthOrNow($a[0] ?? null), $list); $g['remarques'] = Remarques::between($u, $g['month'] . '-01', $g['month'] . '-31'); return $g;
            }],
            'demandeModifier' => ['roles' => $W, 'write' => true, 'fn' => fn($u, $a) => Demandes::modifier($u, $a[0] ?? '', $a[1] ?? [])],
            'demandeReouvrir' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::reouvrir($u, $a[0] ?? '')],
            'demandeReponseDirection' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::repondreDirection($u, $a[0] ?? '', $a[1] ?? '', $a[2] ?? '')],
            'demandeDocuments' => ['roles' => $S, 'fn' => fn($u, $a) => Demandes::documentsPour($u, $a[0] ?? '')],
            'accesEnvoyerEmail' => ['roles' => ['admin'], 'write' => true, 'fn' => fn($u, $a) => Agents::sendAccessByEmail($u, $a[0] ?? '')],
            'demandeCloturerPretes' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::cloturerPretes($u)],
            'demandeCloturer' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::cloturer($u, $a[0] ?? '', $a[1] ?? null)],
            'demandeAnnulerCloture' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::annulerCloture($u, $a[0] ?? '')],
            'envoiAnnuler' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::annulerEnvoi($u, $a[0] ?? '')],
            'demandeSupprimer' => ['roles' => $W, 'write' => true, 'fn' => fn($u, $a) => Demandes::supprimer($u, $a[0] ?? '')],
            'demandesList' => ['roles' => $W, 'fn' => fn($u) => Demandes::lister($u)],
            'demandeCreate' => ['roles' => $W, 'write' => true, 'fn' => fn($u, $a) => Demandes::create($u, $a[0] ?? [])],
            'documentsList' => ['roles' => $W, 'fn' => fn($u, $a) => Documents::list($u, $a[0] ?? null)],
            'documentDownload' => ['roles' => $W, 'fn' => fn($u, $a) => Documents::download($u, $a[0] ?? '')],
            // ----- responsable d’équipe / admin -----
            'agentsVisible' => ['roles' => $S, 'fn' => fn($u, $a) => array_map([Agents::class, 'publicAgent'], self::filtrerType(Agents::visibleTo($u), !empty($a[0])))],
            'autoPointageGet' => ['roles' => $S, 'fn' => fn($u) => Auto::get($u)],
            'autoPointageSet' => ['roles' => $S, 'fn' => fn($u, $a) => Auto::set($u, $a[0] ?? [])],
            'pointerCompleter' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Pointage::completer($u, $a[0] ?? [])],
            'pointer' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; if (!self::inScope($u, $o['agent_id'] ?? '')) throw httpErr("Cet agent n'est pas dans votre groupe", 'FORBIDDEN');
                return Pointage::setStatus($o['agent_id'], $o['date'] ?? '', $o['date_fin'] ?? null, $o['statut'] ?? '');
            }],
            'contratsLite' => ['roles' => $S, 'fn' => fn() => Contrats::effectifs()],
            'agentsManage' => ['roles' => $S, 'fn' => function ($u) {
                $all = Agents::list();
                if ($u['role'] !== 'admin') $all = array_values(array_filter($all, fn($x) => Agents::suit($u, $x) && $x['role'] === 'agent' && $x['origine'] === ''));
                return array_map([Agents::class, 'publicAgent'], Agents::alpha($all));
            }],
            'emailControle' => ['roles' => ['admin'], 'fn' => fn($u, $a) => EmailEspaces::controle($a[0] ?? '', Store::prefix() === '' ? 'ADMIN' : Tenants::code())],
            // « Mon profil » des comptes d'entreprise : photo en pastille (la personne), nom / naissance / reliquat de départ en lecture seule, demande de régularisation
            'badgesDonnees' => ['roles' => ['admin', 'chef'], 'fn' => fn($u) => Badges::donnees($u)],
            'badgesPhotos' => ['roles' => ['admin', 'chef'], 'fn' => fn($u, $a) => Badges::photos($u, $a[0] ?? [])],
            'badgesReglagesSave' => ['roles' => ['admin'], 'write' => true, 'fn' => fn($u, $a) => Badges::reglagesEnregistrer($u, $a[0] ?? [])],
            'badgesHistorise' => ['roles' => ['admin', 'chef'], 'write' => true, 'fn' => fn($u, $a) => Badges::historiser($u, $a[0] ?? [])],
            'profilMoi' => ['roles' => ['agent', 'chef', 'admin', 'client'], 'fn' => fn($u) => Profil::moi($u)],
            'profilPhotoSave' => ['roles' => ['agent', 'chef', 'admin', 'client'], 'write' => true, 'fn' => fn($u, $a) => Profil::photoEnregistrer($u, $a[0] ?? '')],
            'profilRegularisation' => ['roles' => ['agent', 'chef'], 'write' => true, 'fn' => fn($u, $a) => Profil::regularisation($u, $a[0] ?? [])],
            'agentCreate' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Agents::create($u, $a[0] ?? [])],
            'agentsUpdateMany' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Agents::updateMany($u, $a[0] ?? [], $a[1] ?? [])],
            'agentDelete' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Agents::supprimer($u, $a[0] ?? '', $a[1] ?? '')],
            'agentUpdate' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Agents::update($u, $a[0] ?? '', $a[1] ?? [])],
            'agentEnvoyerAcces' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Agents::sendAccess($u, $a[0] ?? '', $a[1] ?? '')],
            'agentPassword' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { Agents::setPassword($u, $a[0] ?? '', (string)($a[1] ?? '')); return true; }],
            'demandeRepondre' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::repondre($u, $a[0] ?? '', $a[1] ?? '', $a[2] ?? '')],
            'demandesEnvoyer' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::envoyerDirection($u, $a[0] ?? null, $a[1] ?? '')],
            'envoiTraiter' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Demandes::traiterEnvoi($u, $a[0] ?? '', $a[1] ?? '', $a[2] ?? '')],
            'documentUpload' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Documents::upload($u, $a[0] ?? [])],
            'depotAdd' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Documents::depotAdd($u, $a[0] ?? [])],
            'depotList' => ['roles' => $S, 'fn' => fn($u) => Documents::depotList($u)],
            'depotUpdate' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Documents::depotUpdate($u, $a[0] ?? '', $a[1] ?? [])],
            'depotValider' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Documents::depotValider($u, $a[0] ?? [], ($a[1] ?? null) === true)],
            'depotApercu' => ['roles' => $S, 'fn' => fn($u, $a) => Documents::depotApercu($u, $a[0] ?? '')],
            'depotVider' => ['roles' => $S, 'write' => true, 'fn' => fn($u) => Documents::depotVider($u)],
            'depotRejeter' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Documents::depotRejeter($u, $a[0] ?? [])],
            'documentUpdate' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; return Documents::update($u, $o['id'] ?? '', $o); }],
            'documentDelete' => ['roles' => $S, 'write' => true, 'fn' => function ($u, $a) { Documents::remove($u, $a[0] ?? ''); return true; }],
            'ficheApercu' => ['roles' => $S, 'fn' => function ($u, $a) { $o = $a[0] ?? []; return DocData::ficheApercu($o['month'] ?? '', $o['contrat'] ?? '', Agents::visibleTo($u)); }],
            'exportFiche' => ['roles' => $V, 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; if ($u['role'] === 'client') { $o['tous'] = false; if ($u['contrat'] !== '') $o['contrat'] = $u['contrat']; }
                $data = DocData::ficheData($o['month'] ?? '', $o['contrat'] ?? '', ['prevu' => !empty($o['prevu']), 'tous' => !empty($o['tous']), 'agents' => Agents::visibleTo($u)]);
                return Export::render('fiche', $data, $o['format'] ?? 'xlsx', 'Fiche_pointage_' . ($o['month'] ?? ''));
            }],
            // ----- onglet Setup -----
            'setupGet' => ['setup' => true, 'fn' => function ($u) {
                $vals = Params::get();
                if ($vals['client_emails'] === '') { $em = []; foreach (Contrats::contrats() as $c) if ($c['client_email'] !== '') foreach (preg_split('/[\s,;]+/', $c['client_email']) as $x) if ($x !== '' && !in_array($x, $em, true)) $em[] = $x; $vals['client_emails'] = implode(', ', array_slice($em, 0, 4)); }
                if ($vals['staff_emails'] === '' && strpos($vals['direction_nom'], '@') !== false) {
                    $resp = array_values(array_filter(preg_split('/[\s,;]+/', $vals['direction_nom']), fn($x) => strpos($x, '@') !== false));
                    $anciens = array_values(array_filter(preg_split('/[\s,;]+/', $vals['direction_email'])));
                    $vals['direction_email'] = implode(', ', array_slice($resp, 0, 2));
                    $vals['staff_emails'] = implode(', ', array_map(fn($x) => $x . '|0', array_slice(array_values(array_filter($anciens, fn($x) => !in_array($x, $resp, true))), 0, 4)));
                }
                return ['defs' => Params::defsForClient(), 'values' => $vals, 'isAdmin' => $u['role'] === 'admin', 'status' => Setup::status()];
            }],
            'setupSave' => ['setup' => true, 'write' => true, 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; if (array_key_exists('facturation', $o) && $u['role'] !== 'admin') unset($o['facturation']); $res = Params::set($o); $comptes = [];
                if (array_key_exists('client_emails', $o) && $u['role'] === 'admin') $comptes = array_merge($comptes, Contrats::ensureClientAccounts($u));
                if ((array_key_exists('direction_email', $o) || array_key_exists('staff_emails', $o)) && $u['role'] === 'admin') { Params::set(['direction_nom' => '']); $comptes = array_merge($comptes, Contrats::ensurePrestataireAccounts($u)); }
                return (array_key_exists('client_emails', $o) || array_key_exists('direction_email', $o) || array_key_exists('staff_emails', $o)) && $u['role'] === 'admin' ? array_merge($res, ['comptes' => $comptes]) : $res;
            }],
            'logoUpload' => ['setup' => true, 'write' => true, 'fn' => fn($u, $a) => Params::logoUpload($a[0] ?? [])],
            'logoRemove' => ['setup' => true, 'write' => true, 'fn' => fn($u, $a) => Params::logoRemove($a[0] ?? '')],
            'logoView' => ['setup' => true, 'fn' => fn($u, $a) => Params::logoView($a[0] ?? '')],
            'bordereauAnalyser' => ['setup' => true, 'fn' => fn($u, $a) => Bordereau::analyser($a[0] ?? [])],
            'typesDemandeGet' => ['setup' => true, 'fn' => fn() => Demandes::typesConfig()],
            'typesDemandeSave' => ['setup' => true, 'write' => true, 'fn' => fn($u, $a) => Demandes::typesSave($u, $a[0] ?? [])],
            'contratsGet' => ['setup' => true, 'fn' => function () {
                $chefs = array_map(fn($c) => ['id' => $c['id'], 'nom' => $c['nom'], 'contrat' => $c['contrat']], array_values(array_filter(Agents::list(), fn($a) => $a['role'] === 'chef' && $a['actif'] === '1')));
                return ['contrats' => Contrats::contrats(), 'fonctions' => Contrats::fonctions(), 'chefs' => $chefs];
            }],
            'contratsSave' => ['setup' => true, 'write' => true, 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; $res = ['contrats' => Contrats::saveContrats($o['contrats'] ?? []), 'fonctions' => Contrats::saveFonctions($o['fonctions'] ?? [])];
                $res['comptes'] = $u['role'] === 'admin' ? Contrats::ensureClientAccounts($u) : []; return $res;
            }],
            // ----- admin -----
            'moisList' => ['roles' => $A, 'fn' => fn() => Pointage::monthsWithData()],
            'attachementQte' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; if (DocData::validation($o['contrat'] ?? '', $o['mois'] ?? '')) throw httpErr('Attachement validé : rouvrez-le pour modifier une quantité.'); Contrats::saveOverride($o); return true; }],
            'attachementValider' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; return DocData::valider($u, $o['month'] ?? '', $o['contrat'] ?? ''); }],
            'attachementRouvrir' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) { $o = $a[0] ?? []; return DocData::rouvrir($u, $o['month'] ?? '', $o['contrat'] ?? ''); }],
            'attachementFacturer' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) { self::facturationOk(); $o = $a[0] ?? []; return DocData::facturer($u, $o['month'] ?? '', $o['contrat'] ?? '', $o); }],
            'contratsSynthese' => ['roles' => $V, 'fn' => fn($u) => Contrats::synthese($u['role'] === 'admin', $u['role'] !== 'chef', $u['role'] === 'client' ? $u['contrat'] : '')],
            'attachementPreview' => ['roles' => ['admin', 'chef'], 'fn' => function ($u, $a) { self::exportsOk($u); return DocData::attachementData($a[0] ?? '', $a[1] ?? ''); }],
            'exportAttachement' => ['roles' => ['admin', 'chef', 'client'], 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; self::clientScope($u, $o['contrat'] ?? ''); self::exportsOk($u);
                $d = DocData::attachementData($o['month'] ?? '', $o['contrat'] ?? '');
                if ($u['role'] === 'client' && !$d['verrouille']) throw httpErr("Cet attachement n'est pas encore validé", 'FORBIDDEN');
                return Export::render('attachement', $d, $o['format'] ?? 'xlsx', 'Attachement_N' . $d['numero'] . '_' . ($o['month'] ?? ''));
            }],
            'factureCopie' => ['roles' => ['admin', 'chef', 'client'], 'fn' => function ($u, $a) {
                self::facturationOk(); $o = $a[0] ?? []; self::clientScope($u, $o['contrat'] ?? ''); self::exportsOk($u);
                if (empty(DocData::attachementData($o['month'] ?? '', $o['contrat'] ?? '')['facture_numero'])) throw httpErr("Cette facture n'est pas encore établie", 'FORBIDDEN');
                $d = DocData::factureData($o['month'] ?? '', $o['contrat'] ?? '');
                return Export::render('facture', $d, $o['format'] ?? 'xlsx', 'Facture_' . preg_replace('/[^\w-]+/', '_', (string)($d['facture_numero'] ?: ($o['month'] ?? ''))));
            }],
            'exportFacture' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) {
                self::facturationOk(); $o = $a[0] ?? [];
                if (!empty($o['facture_numero'])) DocData::facturer($u, $o['month'] ?? '', $o['contrat'] ?? '', $o);
                elseif (empty(DocData::attachementData($o['month'] ?? '', $o['contrat'] ?? '')['facture_numero'])) throw httpErr('N° de facture obligatoire');
                $d = DocData::factureData($o['month'] ?? '', $o['contrat'] ?? '');
                return Export::render('facture', $d, $o['format'] ?? 'xlsx', 'Facture_' . preg_replace('/[^\w-]+/', '_', (string)($d['facture_numero'] ?: ($o['month'] ?? ''))));
            }],
            'connexions' => ['roles' => $A, 'fn' => function ($u) { $o = ['maintenant' => nowIso()]; if (Tenants::isOwner($u)) { $o['entreprises'] = Tenants::activityAll($u); $o['journal'] = Auth::journal(); } else $o['gens'] = Auth::activity(); return $o; }], // l'éditeur voit toutes les sociétés
            'cacheVider' => ['roles' => $A, 'fn' => function () { Store::reset(); return ['ok' => true, 'at' => nowIso()]; }],
            'repairStructure' => ['roles' => $A, 'write' => true, 'fn' => fn() => Setup::repairStructure()],
            'vider' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Setup::vider($a[0] ?? '', $a[1] ?? '')],
            'pointageExport' => ['roles' => $A, 'fn' => fn($u, $a) => Archive::exportXlsx($u, $a[0] ?? [])],
            // Documents RH préremplis : la mise en page PDF n'existe pas encore dans la version PHP (voir PORT.md)
            'modeleDonnees' => ['roles' => $S, 'fn' => fn($u, $a) => Modeles::donnees($u, $a[0] ?? [])],
            'modeleApercu' => ['roles' => $S, 'fn' => fn($u, $a) => Modeles::html($u, $a[0] ?? [])],
            'modeleGenerer' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => Modeles::generer($u, $a[0] ?? [])],
            // ----- console de l'éditeur : sociétés, licences (plusieurs sociétés dans la même base) -----
            'clients' => ['roles' => $A, 'fn' => fn($u) => Tenants::clients($u)],
            'clientCreate' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::create($u, $a[0] ?? [])],
            'clientUpdate' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::update($u, $a[0] ?? '', $a[1] ?? [])],
            'annuaireRecuperation' => ['roles' => $A, 'fn' => fn($u) => Tenants::recuperation($u)],
            'annuaireRecuperer' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::recuperer($u, $a[0] ?? [])],
            'clientDelete' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::remove($u, $a[0] ?? '', $a[1] ?? '')],
            'clientAcces' => ['roles' => $A, 'fn' => fn($u, $a) => Tenants::access($u, $a[0] ?? '', $a[1] ?? '')],
            'clientUtilisateurs' => ['roles' => $A, 'fn' => fn($u, $a) => Tenants::users($u, $a[0] ?? '')],
            'clientAdmins' => ['roles' => $A, 'fn' => fn($u, $a) => Tenants::admins($u, $a[0] ?? '')],
            'clientAdminUpdate' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::adminUpdate($u, $a[0] ?? '', $a[1] ?? [])],
            'clientAdminAcces' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::adminSendAccess($u, $a[0] ?? '', $a[1] ?? '')],
            'editeurContact' => ['roles' => $A, 'fn' => function ($u) { Tenants::requireOwner($u); return Tenants::contact(); }],
            'editeurContactSave' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Tenants::setContact($u, $a[0] ?? [])],
            'smtpGet' => ['roles' => $A, 'fn' => function ($u) { Tenants::requireOwner($u); return Mail::reglagesGet(); }],
            'smtpSave' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) { Tenants::requireOwner($u); return Mail::reglagesSave($a[0] ?? []); }],
            'mailJournal' => ['roles' => $A, 'fn' => function ($u) { Tenants::requireOwner($u); return Mail::journal(); }],
            'smtpTest' => ['roles' => $A, 'fn' => function ($u) {
                Tenants::requireOwner($u); $to = trim((string)($u['email'] ?? '')) ?: (string)Tenants::contact()['email'];
                if (!Format::validEmail($to)) throw httpErr("Renseignez d'abord votre e-mail (Mon contact) pour recevoir le message d'essai");
                Mail::send(['to' => $to, 'subject' => "Sijil : essai d'envoi d'e-mail", 'body' => "Si vous lisez ce message, l'envoi des e-mails de Sijil fonctionne."]); return ['envoye' => true, 'to' => $to];
            }],
            'clientEnvoyer' => ['roles' => $A, 'fn' => fn($u, $a) => Tenants::envoyerMessage($u, $a[0] ?? '', $a[1] ?? '', $a[2] ?? '')],
            'demoSwitch' => ['fn' => fn($u, $a) => Demo::switchTo((string)($a[0] ?? ''))],
            'demoStatus' => ['roles' => $A, 'fn' => function ($u) { Tenants::requireOwner($u); return Demo::status(); }],
            'demoReset' => ['roles' => $A, 'fn' => function ($u) { Tenants::requireOwner($u); return Demo::reset($u); }],
            'prospects' => ['roles' => $A, 'fn' => fn($u) => Prospects::list($u)],
            'prospectUpdate' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Prospects::update($u, $a[0] ?? '', $a[1] ?? [])],
            'prospectConvertir' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Prospects::convertir($u, $a[0] ?? '', $a[1] ?? [])],
            'clientTest' => ['roles' => $A, 'fn' => fn($u, $a) => Tenants::test($u, $a[0] ?? '')],
            'agentsImportAnalyser' => ['roles' => $A, 'fn' => fn($u, $a) => AgentsImport::analyser($u, $a[0] ?? [])],
            'agentsImportAppliquer' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => AgentsImport::appliquer($u, $a[0] ?? [])],
            'agentFiche' => ['roles' => $V, 'fn' => fn($u, $a) => AgentFiche::get($u, $a[0] ?? '', $a[1] ?? null)],
            // Dossier administratif (pièces scannées) : l'agent, le prestataire, le responsable autorisé (acces_rh) et le client lisent ; écriture : administrateur ou responsable autorisé.
            'dossierList' => ['roles' => ['agent', 'chef', 'admin', 'client'], 'fn' => fn($u, $a) => DossierAdmin::lister($u, $a[0] ?? null)],
            'dossierResume' => ['roles' => ['chef', 'admin', 'client'], 'fn' => fn($u) => DossierAdmin::resume($u)],
            'dossierAdd' => ['roles' => $W, 'write' => true, 'fn' => fn($u, $a) => DossierAdmin::ajouter($u, $a[0] ?? [])],
            'dossierUpdate' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => DossierAdmin::modifier($u, $a[0] ?? '', $a[1] ?? [])],
            'dossierDecider' => ['roles' => $S, 'write' => true, 'fn' => fn($u, $a) => DossierAdmin::decider($u, $a[0] ?? '', $a[1] ?? '', $a[2] ?? '')],
            'dossierDownload' => ['roles' => ['agent', 'chef', 'admin', 'client'], 'fn' => fn($u, $a) => DossierAdmin::telecharger($u, $a[0] ?? '')],
            'dossierDelete' => ['roles' => $W, 'write' => true, 'fn' => fn($u, $a) => DossierAdmin::supprimer($u, $a[0] ?? '')],
            'dossierJournal' => ['roles' => $A, 'fn' => fn($u) => DossierAdmin::journal($u)],
            'ficheRhGet' => ['roles' => $A, 'fn' => fn($u, $a) => AgentsImport::ficheGet($u, $a[0] ?? '')],
            'ficheRhSave' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => AgentsImport::ficheSave($u, $a[0] ?? '', $a[1] ?? [])],
            'pointageImportAnalyser' => ['roles' => $A, 'fn' => fn($u, $a) => PointageImport::analyser($a[0] ?? [])],
            'pointageImportAppliquer' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => PointageImport::appliquer($u, $a[0] ?? [])],
            'apropos' => ['roles' => $A, 'fn' => function () { $c = Tenants::contact(); $l = Tenants::licence(); return ['societe' => Params::get()['prestataire_nom'], 'code' => Tenants::code(), 'licence' => ['statut' => 'actif', 'fin' => $l['fin'] ?? '', 'jours' => $l['restant'] ?? null, 'illimitee' => !$l], 'editeur' => ['nom' => $c['nom'] ?? CFG()['EDITEUR'], 'email' => $c['email'] ?? '', 'tel' => $c['tel'] ?? ''], 'version' => CFG()['VERSION'], 'copyright' => CFG()['COPYRIGHT']]; }],
            'commentaire' => ['roles' => $A, 'write' => true, 'fn' => function ($u, $a) {
                $o = $a[0] ?? []; $sujet = mb_substr(trim((string)($o['sujet'] ?? '')), 0, 120); $message = mb_substr(trim((string)($o['message'] ?? '')), 0, 4000);
                if (mb_strlen($message) < 5) throw httpErr('Écrivez votre commentaire');
                if (!Format::allow('CMT_' . $u['id'], 5, 3600)) throw httpErr('Trop de messages : réessayez dans une heure');
                $to = (conf('editeur', [])['email'] ?? '');
                if ($to === '') throw httpErr("L'éditeur n'a pas encore indiqué son adresse e-mail : contactez-le directement");
                Mail::send(['to' => $to, 'replyTo' => $u['email'], 'subject' => '[Sijil] ' . (Params::get()['prestataire_nom'] ?: 'Client') . ' — ' . ($sujet ?: 'Commentaire'), 'body' => $message . "\n\n— " . $u['nom'] . ' <' . $u['email'] . ">\nVersion : " . CFG()['VERSION']]);
                return ['envoye' => true];
            }],
            'backupCreate' => ['roles' => $A, 'write' => true, 'fn' => fn($u) => Setup::backup($u)],
            'backupList' => ['roles' => $A, 'fn' => fn() => Setup::listBackups()],
            'backupExport' => ['roles' => $A, 'fn' => fn($u, $a) => Sauvegarde::exporter($u, $a[0] ?? [])],
            'backupTelecharger' => ['roles' => $A, 'fn' => fn($u, $a) => Sauvegardes::fichier((string)($a[0] ?? ''), Sauvegarde::espace())],
            'backupJournal' => ['roles' => $A, 'fn' => fn() => Sauvegardes::journal(Sauvegarde::espace(), 30)],
            'backupInspecter' => ['roles' => $A, 'fn' => fn($u, $a) => Sauvegarde::inspecter($u, $a[0] ?? [])],
            'backupImport' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Sauvegarde::importer($u, $a[0] ?? [])],
            'agentsExport' => ['roles' => $A, 'fn' => fn($u) => AgentsImport::exporter($u)],
            'backupRestore' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Setup::restore($u, $a[0] ?? '', $a[1] ?? '')],
            'backupDelete' => ['roles' => $A, 'write' => true, 'fn' => fn($u, $a) => Setup::removeBackup($a[0] ?? '')],
        ];
    }

    /** Seule entrée appelée par l'interface : enveloppe { ok, data | error, code }. */
    public static function call($token, $name, $args): array {
        try {
            $h = self::handlers()[$name] ?? null;
            if (!$h) throw httpErr('Fonction inconnue : ' . $name);
            Tenants::useSans(); // chaque appel repart de l'espace principal ; la session désigne ensuite la société
            $user = null;
            if (empty($h['pub'])) {
                // Session solo (Sijil Solo) : n'ouvre QUE les appels marqués `solo`, jamais un appel d'entreprise, même sans contrôle de rôle.
                $solo = SoloEspace::depuisJeton($token);
                if ($solo !== null) { if (empty($h['solo'])) throw httpErr('Accès refusé', 'FORBIDDEN'); if (!empty($solo['demo']) && !empty($h['write'])) throw httpErr('Désactivé dans la démonstration', 'DEMO'); $user = $solo; }
                else $user = Auth::userFromToken($token);
            }
            if ($user && Demo::isDemo() && Demo::blocked($name)) throw httpErr('Désactivé dans la démonstration', 'DEMO');
            if ($user && !empty($h['write']) && Tenants::lectureSeule() && !in_array($name, self::LECTURE_OK, true)) { $li = Tenants::licence(); throw httpErr('Licence expirée le ' . implode('/', array_reverse(explode('-', $li['fin']))) . ' : consultation seule (blocage dans ' . $li['blocage_dans'] . ' jour(s)). Contactez l\'éditeur pour renouveler.', 'LECTURE_SEULE'); }
            if (!empty($h['roles']) && !in_array($user['role'], $h['roles'], true)) throw httpErr('Accès refusé', 'FORBIDDEN');
            if (!empty($h['setup']) && !Auth::canSetup($user)) throw httpErr("Accès au Setup non autorisé (demandez-le à l'administrateur)", 'FORBIDDEN');
            $run = fn() => $h['fn']($user, is_array($args) ? $args : [], $token);
            return ['ok' => true, 'data' => !empty($h['write']) ? Store::withLock($run) : $run()];
        } catch (SijilError $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errCode];
        } catch (Throwable $e) {
            error_log($e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return ['ok' => false, 'error' => conf('debug') ? $e->getMessage() : 'Erreur interne du serveur', 'code' => 'ERR'];
        }
    }
}
