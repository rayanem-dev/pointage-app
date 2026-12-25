# Suivre la version Apps Script (guide de mise à jour)

**Dernière version portée : 3.54.0** — commit Apps Script de référence : `ffe72c57a36018177d0b8ef7947fcdcb47f37252`

## 1. Régénérer ce qui se déduit tout seul
```
node appscript/dev/gen-php.js
```
Met à jour : l'interface (`public/app.html`), la configuration (tables, rôles, types de demandes…, `src/Generated.php`), le journal des nouveautés, la charte et le schéma SQL (`schema.sql`).
Nouvelles colonnes : relancer `install.php` ne suffit pas (il ne modifie pas les tables existantes) ; ajoutez les colonnes avec `ALTER TABLE` indiqué dans les notes de version, ou exécutez `php -r 'require "src/bootstrap.php"; Setup::repairStructure();'` après avoir ajouté la colonne à `schema.sql`.

## 2. Voir ce qui a changé côté serveur
```
git diff --stat ffe72c57a36018177d0b8ef7947fcdcb47f37252 -- appscript/*.gs
git diff ffe72c57a36018177d0b8ef7947fcdcb47f37252 -- appscript/Demandes.gs        # par module
```
Correspondance des modules :

| Apps Script | PHP | Remarque |
|---|---|---|
| Main.gs (HANDLERS) | src/Rpc.php | mêmes noms d'appels, mêmes rôles |
| Store.gs | src/Store.php, Props.php, Cache.php | MySQL à la place de Sheets ; sessions et « propriétés » en base |
| Config.gs, Changelog.gs, Charte.gs | src/Generated.php (généré) | ne pas modifier à la main |
| Auth.gs, Agents.gs, Params.gs, Contrats.gs, Demandes.gs, Remarques.gs, Documents.gs, DocData.gs, Pointage.gs, Cycle.gs, Holidays.gs, Dates.gs, Format.gs, Mail.gs, Auto.gs, Setup.gs, Archive.gs, Import.gs, Bordereau.gs | src/<même nom>.php (Import.gs → PointageImport.php) | port ligne à ligne ; garder les mêmes messages d'erreur |
| Export.gs | src/Export.php, Sheet.php, Xlsx.php, SheetPdf.php | le document est décrit dans une `Sheet` puis écrit en .xlsx / .pdf |
| Tenants.gs, Prospects.gs, Installer.gs | (non repris) | pas de multi-clients ni de console éditeur |

## 3. Vérifier
```
SIJIL_CONFIG=/chemin/config-test.php sh php/tests/parity.sh
SIJIL_CONFIG=/chemin/config-test.php php php/tests/unit.php
```
Le test de parité rejoue le même scénario (`tests/scenario.js`) sur Apps Script (simulateur) et sur PHP et compare chaque réponse (identifiants et dates normalisés). Pour une nouvelle fonctionnalité, **ajoutez des pas au scénario** : un écart apparaît tout de suite.
Écarts volontaires : console éditeur (`me.owner`), lecture automatique des scans (OCR), tâche planifiée (cron.php).

## 4. Après la mise à jour
Mettez à jour la version et le commit de référence en tête de ce fichier.


## v3.49.0 — table `FichesRH`

Nouvelle table (fiche RH confidentielle des agents) : sur une installation existante, exécutez le `CREATE TABLE` de `FichesRH` qui figure dans `schema.sql` (les autres tables ne changent pas).


## v3.50.0 — documents RH préremplis

- Nouvelle colonne `acces_rh` dans la table `Agents` : `ALTER TABLE` à passer sur une installation existante (voir `schema.sql`).
- Porté en 3.52.1 : `Modeles.php` (données, aperçu HTML identique) et `ModelePdf.php` (PDF fabriqué par le serveur, police Helvetica, accents français, logo du prestataire) ; l'aperçu HTML et le PDF peuvent différer légèrement de typographie (Times côté Apps Script).


## Plusieurs sociétés dans la même base

Aucune migration : l'installation existante est l'espace principal (tables sans préfixe). La table commune `clients` (annuaire) existe déjà dans `schema.sql`. Après la mise à jour, créez les sociétés depuis la console (« Clients »). Les tables d'une société sont créées automatiquement ; chaque mise à jour qui ajoute une table ou une colonne doit alors être passée sur l'espace principal **et** sur chaque société (préfixe `c_<code>_`) : à l'ouverture d'une société, le bouton Setup → Maintenance « Réparer la structure » crée les tables manquantes.

## Sauvegarde en fichier et export des agents (3.52.0)
- `Sauvegarde.php` (miroir de `Sauvegarde.gs`) : `backupExport` / `backupImport` échangent un fichier `.json` de format `sijil-sauvegarde` (tables, pointage jour par jour, documents et logos au choix). Un fichier fait par une version se restaure dans l'autre.
- Mots de passe : Apps Script → PHP, les comptes gardent leur mot de passe ; PHP → Apps Script, les mots de passe bcrypt ne sont pas lisibles : les comptes gardent leur mot de passe actuel (celui de l'administrateur qui restaure pour un compte inconnu).
- `AgentsImport::exporter` (`agentsExport`) : classeur Excel de la liste des agents avec la fiche RH, relisible par l'import.

## v3.53.0 — dates de contrat de l'agent
Nouvelles colonnes `contrat_debut` et `contrat_fin` dans la table `agents` (préfixée `c_<code>_` pour chaque société) : sur une installation existante, passez pour chaque jeu de tables :
`ALTER TABLE agents ADD COLUMN contrat_debut VARCHAR(190) NOT NULL, ADD COLUMN contrat_fin VARCHAR(190) NOT NULL;` (voir `schema.sql` pour le type exact des colonnes).

## v3.55.0 — API d'administration JawlaDev (lecture seule)
`GET /jawla-admin/v1/clients` et `/jawla-admin/v1/ping` (`public/jawla-admin.php`, `src/JawlaAdmin.php`, réécriture dans `.htaccess`), signées en HMAC-SHA256 avec la clé secrète `JAWLA_ADMIN_KEY` (variable d'environnement de l'hébergement, ou `jawla_admin_key` de `config.php` ; jamais dans le dépôt). Aucune écriture dans la base : jetons à usage unique, compteur (30 appels / minute) et journal sont des fichiers de `data/jawla-admin/`. Aucune migration. Test : `php tests/jawla_admin.php`.

## v3.56.0 — actions de l'API d'administration JawlaDev
`POST /jawla-admin/v1/evaluation` (crée l'espace d'essai et envoie l'e-mail d'invitation : lien `?c=CODE&mdp=1` qui ouvre « Mot de passe oublié ? », jamais de mot de passe) et `POST /jawla-admin/v1/licence` (prolonger, fin, suspendre, réactiver, convertir), même signature que `/clients` plus l'en-tête `X-JD-Idem` (une action déjà vue renvoie le même résultat sans rien refaire). Une action ne touche qu'un client ; aucune suppression ; le compte éditeur (espace principal) est intouchable (404). Le type, le début et la limite de licence sont mémorisés dans les propriétés de l'espace principal (`JD_TYPE_<code>`, `JD_DEBUT_<code>`, `JD_LIMITE_<code>` ; la limite est enregistrée et renvoyée mais pas appliquée par Sijil). Journal des actions : `data/jawla-admin/actions.log` (date, action, client, idem). Aucune migration. Tests : `php tests/jawla_admin_actions.php` et `php tests/jawla_mock_compare.php` (comparaison avec `app-admin-mock.php` de la vitrine, copié sans modification).

## v3.58.0 : dossier administratif de l'agent (PHP seulement)
`php/src/DossierAdmin.php` + table `dossieradmin` (créée automatiquement au premier accès : `Store::readTable` recrée une table absente). Droits : agent = son dossier en lecture ; administrateur et responsable avec `acces_rh` = lecture/écriture ; client = lecture des agents de son contrat. Journal des accès dans la propriété `DOSSIER_JOURNAL` (300 derniers événements). Test : `php tests/dossier.php`. Pas d'équivalent Apps Script (version abandonnée).

## v3.68.0 : sauvegardes selon la règle commune JawlaDev
`php/src/Sauvegardes.php` (docs/SAUVEGARDES-MULTISITES.md du dépôt de la console) : fichiers chiffrés AES-256-GCM dans `data/sauvegardes/<ESPACE>/`, manifeste, rotation 7 + 12 mois, restauration refusée hors de l'espace d'origine, journal. Routes signées dans `JawlaAdmin.php` (`sauvegardes`, `sauvegarde`, `sauvegardes/<id>/fichier`, `restauration`) et téléchargement par jeton à usage unique (`public/jawla-admin.php`). Anciennes sauvegardes (`data/backups/B*.json`) toujours listées et restaurables. Tests : `php tests/sauvegardes.php` (vide la base de test).

## 3.75.0 — Sijil Solo, étape 1 (reconnaissance de l'adresse e-mail)
- `php/src/EmailEspaces.php` : cherche une adresse dans la table des agents de chaque entreprise de l'annuaire (et l'espace éditeur, code `ADMIN`), à la demande : aucune table d'index, donc jamais périmé (restauration, import). Démonstration, agents désactivés et matériel ignorés.
- Résultat : `entreprise` (une seule active), `conflit` (plusieurs actives), `inactive` (suspendues, échues ou bloquées : jamais de repli sur le solo), `solo` (nulle part).
- RPC `emailResoudre` (public, 30 appels/min par IP, 1200/h au total, 150 ms minimum) et `emailControle` (administrateur : l'adresse est-elle dans une autre entreprise active ?).
- Test : `php tests/emailespaces.php` (vide la base de test : rejouer `parity.sh` ensuite).
- Aucune colonne ni table nouvelle.

## 3.76.0 — Sijil Solo, étape 2 (adresse e-mail à la connexion, lien de confirmation)
- Écran de connexion : l'e-mail est en premier ; à la saisie, `emailResoudre` complète le code de l'entreprise, ou affiche « E-mail déjà enregistré chez … » (plusieurs entreprises actives), ou un message (entreprise suspendue / échue / bloquée), ou propose le solo.
- `php/src/SoloAcces.php` : `soloLien` (lien de confirmation à usage unique, 15 min ; réponse identique que l'adresse soit libre ou non ; 3 / h par adresse, 10 / h par IP, 200 / h au total) et `soloVerifier` (consomme le lien, revérifie que l'adresse est libre). Aucune session n'est ouverte : l'espace solo arrive à l'étape 3.
- **Fermé par défaut** : `'solo_actif' => true` dans `config.php` pour l'ouvrir (voir `config.sample.php`). `appInfo.solo` l'annonce à l'écran de connexion.
- Test : `php tests/solo_acces.php` (vide la base de test : rejouer `parity.sh` ensuite). Aucune table ni colonne nouvelle (jetons dans la table `cache`).

## 3.77.0 — Sijil Solo, étape 3 (espace solo : données, rôle, appels isolés)
- `php/src/SoloEspace.php` : tables communes `solos`, `solo_evenements`, `solo_conges` (créées au premier usage ; **hors sauvegardes d'entreprise**, sauvegarde dédiée à l'étape 5), rotation (jours T/R, début de la période en cours), calendrier d'un mois (statut prévu, jours fériés, congés, événements personnels avec « au travail » / « à la maison » / « en congé » déduit de la rotation), compteur de jours restants, export, suppression sur demande (SUPPRIMER). Limites : 200 événements, 100 congés de 120 jours, 5 000 comptes (`solo_max`).
- Session propre : jeton → `SOLO|<id>` dans `cache` (30 jours). `Rpc::call` n'accepte une session solo que pour les appels marqués `'solo' => true` (rôle `solo`), refuse tout jeton d'entreprise sur ces appels, et `Auth::userFromToken` refuse un jeton solo. Un nouvel appel d'entreprise est donc fermé au solo par défaut, sans rien à ajouter.
- L'adresse est revérifiée toutes les 24 h : si une entreprise l'a ajoutée, le compte passe `rattache` (rien n'est fusionné) et la session s'arrête. `solo_actif` retiré de `config.php` = toutes les sessions solo s'arrêtent.
- `soloVerifier` ouvre maintenant la session : `{ email, token, user }`.
- Test : `php tests/solo_espace.php` (43 vérifications, dont la matrice complète des appels dans les deux sens). Vide la base de test : rejouer `parity.sh` ensuite.

## 3.78.0 — Sijil Solo, étape 4 (écrans)
- `appscript/App.html` : `renderSolo` (en-tête `header.top` « Sijil Solo », 3 pages : calendrier du mois avec compteur, congés et événements, mon compte), `SoloRotationForm` (modèles 4/4, 14/14, 15/15, 28/28, 7/7 ; première connexion), et `soloConfirmation` : le lien `?solo=…` ouvre la session (`sessionStorage` : `tk` + `solo=1` ; `bootInfo2` appelle alors `soloMoi` au lieu de `me`). `Style.html` : classes `.solo-*`.
- Toujours fermé par défaut (`solo_actif`). Pas de session mémorisée « resume » pour le solo : la session dure 30 jours côté serveur.

## 3.79.0 — Sijil Solo, étape 5 (dormants, sauvegarde SOLO, chiffres pour la console)
- `SoloEspace::maintenance()` (appelée une fois par jour par `Auto::run` quand `solo_actif`) : un compte sans connexion depuis 335 jours (`solo_dormant_jours` − 30, 365 par défaut) reçoit UN avertissement (colonne `solos.avert_le`, ajoutée automatiquement ; 50 e-mails au plus par passage), puis il est supprimé avec ses congés et événements s'il ne s'est pas reconnecté 30 jours plus tard. Pas d'avertissement envoyé = pas de suppression. Une connexion (ou une session qui sert) annule l'avertissement.
- Sauvegarde : espace `SOLO` (portée `solo`) dans `Sauvegardes::espaces()` quand le solo est ouvert ; contenu = les trois tables solo seulement ; **7 jours conservés, jamais de mensuelle** ; restauration protégée (retaper `SOLO`), sauvegarde « avant restauration » ; la console (`/sauvegarde` « tous ») la prend aussi, la tâche planifiée est un filet (une par jour au plus, si aucune n'a moins de 20 h). Les données d'un compte supprimé disparaissent des sauvegardes automatiques sous 7 jours ; une sauvegarde « avant restauration » ou manuelle peut les garder jusqu'à 30 jours / tant qu'elle n'est pas supprimée.
- Console JawlaDev : `/clients` ajoute `solo: { comptes, actifs_30_jours, plafond }` (chiffres seulement) quand le solo est ouvert ; l'espace `SOLO` apparaît dans la liste des sauvegardes (à signaler à la session de la console).
- Test : `php tests/solo_vie.php` (31 vérifications). Vide la base de test : rejouer `parity.sh` ensuite.

## 3.80.0 — Sijil Solo, étape 6 (transfert vers l'entreprise, passage au payant)
- `php/src/SoloTransfert.php`. **Jamais de fusion automatique.** Une personne ajoutée à une entreprise (agent / responsable / administrateur) voit, sur son accueil, la carte « récupérer mon espace personnel » si un compte solo existe avec son adresse (`soloTransfertEtat` : un booléen). `soloTransfertDemander` envoie un code à 6 chiffres à l'adresse DU COMPTE SOLO (3 par heure ; 30 minutes) ; `soloTransfertAccepter({ code, rotation, export, supprimer })` (5 essais) : reprend la rotation (jours de travail / repos seulement) dans la fiche de l'agent, rend l'export de ses données personnelles (fichier pour elle seule), supprime au choix le compte solo. Les événements et congés personnels n'entrent jamais dans l'entreprise. Sans le code, un administrateur qui créerait un compte avec l'adresse d'une autre personne ne lirait rien.
- `soloConvertir` (éditeur, Vitrine → Abonnés) : crée l'entreprise avec l'adresse du compte solo comme administrateur (`Tenants::creer`), rattache le compte ; le nouvel administrateur récupère son historique par le même transfert.
- Un compte rattaché se rouvre si l'adresse redevient libre (agent désactivé, entreprise supprimée) : historique intact.
- **Piège corrigé** : un appel « write » est exécuté sous `Store::withLock` (transaction annulée si l'appel échoue), ce qui annulait aussi les compteurs d'essais et la consommation des jetons écrits dans `cache`. `soloLien`, `soloVerifier`, `soloTransfertDemander` et `soloTransfertAccepter` ne sont donc pas « write » (l'écriture finale du transfert prend le verrou elle-même).
- Tests : `php tests/solo_transfert.php` (29), `solo_acces.php` (18). Parcours navigateur : conversion par l'éditeur → connexion du nouvel administrateur par son e-mail → carte → code → fichier téléchargé → rotation 28/28.

## 3.81.0 — Sijil Solo, étape 7 (démonstration solo)
- `?solo=demo` → `soloDemo` (public, 30 ouvertures par heure et par IP) : compte fictif partagé `demo@solo.sijil.invalid`, session de 2 h, **lecture seule** (`Rpc::call` refuse tout appel `write` d'une session solo `demo` : code `DEMO`), jeu d'essai (rotation 14/14 commencée 5 jours plus tôt, 3 événements, 1 congé) remis en place une fois par jour. Jamais comptée (plafond, chiffres de la console), jamais supprimée par la tâche des dormants, ni convertie, et son adresse ne reçoit aucun lien. Non proposée sur la page publique (décision du 22/12) : le lien est envoyé après inscription sur la vitrine, comme la démo d'entreprise.
- La pastille « Installer » évite aussi `.demobar`.
- Test : `php tests/solo_demo.php` (19 vérifications).

## 3.82.0 — `naim-kb.json` pour l'assistant Naïm de JawlaDev
- `appscript/dev/gen-naim.js` génère `naim-kb.json` (racine) à partir de `dev/help-data.json` (aucune recopie à la main) : `{schema:1, appli:'sijil', version = version.json, passages:[{id, langue, titre, texte, url, audience}]}`. Un passage = une entrée d'aide dans chaque langue (`id` identique : `aide-<section>-<n>`) ; les entrées qui parlent de l'éditeur, de la console ou du compte suprême sont retirées dans les trois langues ; texte borné à 1 200 caractères (coupé à la dernière phrase). Audience `responsable` pour les sections réservées aux responsables et administrateurs.
- À relancer à chaque version (après `gen-version.js`) : `node dev/gen-naim.js` ; le workflow de déploiement refuse un `naim-kb.json` dont la version n'est pas celle de `version.json`. Test : `dev/naim.test.js` (format, limites, mêmes identifiants dans les trois langues, rien d'interne : éditeur, console, e-mails, téléphones, GitHub, jetons, prix).
- `.htaccess` : `naim-kb.json` reste lisible, `application/json; charset=utf-8`, `no-cache`, CORS `https://naim.jawladev.com`.
- Liens profonds : `https://sijil.jawladev.com/#/aide/<section>.<n>` (aide ouverte et défilée sur l'entrée ; après connexion si besoin). Le bouton Naïm lui-même n'est PAS installé (brique `lib/naim` non fusionnée ; la CSP actuelle autorise déjà `connect-src https:`).

## 3.83.0 — bouton Naïm (assistant de JawlaDev)
- `php/public/naim.js` : brique `lib/naim` 1.3.0 (bouton rond, icône seule) copiée telle quelle ; chargée par `index.php` après `basdepage.js` et montée par `Naim.monter({ app: 'sijil' })` (bas à gauche ; le bas à droite est pris par la langue et le thème). Il répond avec `naim-kb.json` (aide publiée, aucune IA) ; rien n'est conservé.
- La pastille « Installer » évite aussi `.naim-racine` ; un petit style ajoute une marge basse à l'écran de connexion et au pied de page pour que le bouton ne cache pas les liens du bas. La CSP (`connect-src https:`) autorise déjà `https://naim.jawladev.com`.
- Pour mettre la brique à jour : recopier `lib/naim/naim.js` (ne pas modifier son design).

## 3.84.0 — ouverture de Sijil Solo depuis la console
- `SoloAcces::actif()` : ouvert si `config.php` dit `solo_actif => true` OU si l'éditeur l'a ouvert (Props `SOLO_ACTIF` de l'espace principal, mémorisé par requête). `SoloAcces::controles()` (messagerie, adresse publique, tâche planifiée, dossier de données, clé de chiffrement, tables ; ✗ bloquant = ouverture refusée, ⚠ à surveiller), `reglage()` / `definir()` ; appels `soloReglage` / `soloReglageSave` (éditeur seulement). Fermer ne supprime rien. Carte `SoloReglageCard` (Vitrine → Abonnés). Marche à suivre : `php/SOLO.md`. Test : `php tests/solo_ouverture.php` (17).

## 3.85.0 — connexion plus claire, connexion Google facultative pour Sijil Solo
- Écran de connexion (`resoudreEmail` / `soloBloc` dans `App.html`) : adresse reconnue → code entreprise grisé (lecture seule) ; adresse libre (solo ouvert) → code, mot de passe, « Rester connecté » et « Se connecter » masqués (`style.display`, un `display` du CSS l'emporterait sur `hidden`), il reste le bloc solo ; conflit → champs masqués + message. Retaper l'adresse rétablit tout.
- `php/src/SoloGoogle.php` : `soloGoogleDebut` (identifiant client + nonce à usage unique), `soloGoogle` (vérification RS256 du jeton d'identité avec `https://www.googleapis.com/oauth2/v1/certs` gardés 1 h, émetteur, audience, expiration, `email_verified`, nonce ; 20 tentatives / h / IP), `soloGoogleSave` (éditeur ; Props `GOOGLE_CLIENT_ID`, ou `google_client_id` dans config.php). Adresse libre → session solo ; adresse d'entreprise → orientation sans session. CSP : `accounts.google.com` ajouté à `script-src`, `style-src` et `frame-src` (index.php et .htaccess). Test : `php tests/solo_google.php` (26, certificats simulés par une clé de test). Non testé de bout en bout : un vrai compte Google (identifiant client à créer par l'éditeur).

## 3.86.0 — Sijil Solo : mon profil
- `solos` : colonnes `naissance` (DATE) et `photo` (MEDIUMTEXT : data URL JPEG / PNG / WebP ≤ 60 Ko, 600 px au plus, contrôlée par `getimagesizefromstring` ; ajoutées automatiquement). `soloProfilSave` (prénom, naissance, photo ; `''` retire la photo) ; **la photo n'est lue que par `soloMoi`** (`ligne()` sélectionne des colonnes explicites, donc ni la session ni les autres appels ne la transportent) ; elle est dans l'export personnel et dans la sauvegarde SOLO (chiffrée).
- Anniversaire automatique : la date de naissance ajoute « Mon anniversaire » (type `anniversaire`, `auto`) chaque année dans `soloCalendrier` (29 février → 28 hors année bissextile).
- Reliquat de départ : `soloRotationSave` accepte `reliquat` (1 à la durée de la période en cours) : la date de début est alors calculée (aujourd'hui compris) et remplace celle saisie.
- Écrans : pastille ronde (photo réduite à 256 px par canvas, sinon initiale) dans l'en-tête, lien vers « Mon profil » ; page « Mon profil » = profil + rotation (avec reliquat) + compte + suppression.
- Test : `php tests/solo_profil.php` (30). Non fait : profil équivalent pour les comptes d'entreprise (photo, naissance, reliquat) — à décider (fiche RH sensible).

### 3.87 — Mon profil (comptes d'entreprise)
- `php/src/Profil.php` : `profilMoi` (nom, e-mail, fonction, naissance lue dans `FichesRH` pour soi seulement, reliquat de départ), `profilPhotoSave` (pastille en `Props` `PHOTO_<id>`, ≤ 60 Ko, ≤ 600 px, jamais dans les listes), `profilRegularisation` (agent et responsable : crée une Demande de type `regularisation`, masqué des types proposés, traitée par le responsable ; l'administrateur corrige directement ; le client n'en fait pas).
- Reliquat de départ : colonne `Agents.reliquat_depart` (entier + ou −), fixée par l'administrateur ou le responsable, jamais par l'agent lui-même ; ajoutée au seul `reliquat` (T − CR + départ) dans `Cycle::totalsOf` et au solde de `Pointage`. Solo : le champ de rotation s'appelle désormais « Jours restants dans cette période » (pas un solde).
- `me` renvoie `photo` ; `php/tests/compare.js` l'ignore comme `owner|espace`. Test : `php/tests/profil.php`.

### 3.88 — Sijil Solo : vue 1 / 3 / 6 mois, jauges, statistiques
- Interface seulement (`soloCalendrier` appelé une fois par mois affiché, en parallèle) : anneau d'avancement de la période, barre de progression, anneau « part au travail », tuiles (travail / maison / congé / fériés), graphique en barres par mois, rappel du prochain congé et du prochain événement. Choix de la vue mémorisé dans `localStorage` (`soloVue`).

### 3.90 — Sijil Solo : mot de passe facultatif
- `solos.mdp` (bcrypt, ajoutée à la volée) ; `soloConnexion` (publique, non `write` pour que les compteurs d'essais survivent aux échecs : 10/h/adresse, 30/h/IP ; message identique pour compte inconnu, sans mot de passe ou mauvais mot de passe ; calcul bcrypt factice si le compte n'existe pas ; refusée si l'adresse est devenue celle d'une entreprise ou si c'est la démo) ; `soloMotDePasseSave` (8 à 72 caractères, vide = retirer ; l'ancien n'est exigé que si la session a été ouverte avec un mot de passe : clé de cache `SP_<hash du jeton>`, effacée à la déconnexion ; démo refusée).
- Écran : champ mot de passe + bouton dans le bloc Solo de la connexion (le lien et Google restent), carte « Mot de passe (facultatif) » dans « Mon compte ». Test : `php tests/solo_mdp.php` (22).

### 3.91 — Sijil Solo : frise, Ramadan, pointage modifiable, simulation, impression ; tâche opportuniste
- `Holidays::ramadan(from, to)` (mois hégirien 9, du 1er à la veille de l'Aïd el-Fitr). `soloCalendrier` renvoie par jour `prevu`, `statut` (effectif), `modifie`, `ferie_type` (nationale / religieuse / perso) et `ramadan`.
- Table `solo_jours` (jour modifié : T, R, ABS ; supprimée quand identique au prévu ; incluse dans la sauvegarde SOLO, une sauvegarde plus ancienne reste restaurable) ; route `soloJourSave` (écriture, démonstration refusée). Colonnes `solos.entreprise` et `solos.departement` (facultatives, imprimées).
- Interface : frise 3 / 6 mois (`soloFrise`, mêmes classes que la grille de l'entreprise), simulation à l'écran seulement (`S.soloSimMap`), impression par iframe (PDF du navigateur) et Word (HTML `.doc`, sans en-tête d'entreprise). ATTENTION : ne jamais écrire `</body>` ni `</head>` en clair dans `App.html` (index.php les remplace pour injecter les briques).
- `Auto::opportuniste()` (appelée par `me` et `soloMoi`) : sans cron.php (`hasTrigger` faux), au plus une exécution de `Auto::run` par demi-heure, qui ne pose pas `CRON_LAST`. Test : `php tests/solo_jours.php` (29).

### 3.92 — Application Android (TWA)
- `android/` : `twa-manifest.json` (Bubblewrap, `com.jawladev.sijil`, minSdk 24, aucune clé), `README.md` (ce que fait le propriétaire : compte Play, clé de signature gardée chez lui, empreinte SHA-256 publique). Un seul paquet pour Sijil et Sijil Solo (même origine).
- `.github/workflows/android.yml` (manuel) : secrets `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_PASSWORD`, `ANDROID_KEY_ALIAS` ; sans eux, clé de TEST jetable (paquet non publiable). Produit `.aab`, `.apk`, `empreinte.txt` en artefact. Rien n'est envoyé au Play Store.
- `php/public/.well-known/assetlinks.json` (liste d'empreintes vide jusqu'à ce que le propriétaire donne la sienne) + exception `.htaccess` pour `assetlinks.json`.
- Essayé en local : projet généré par `bubblewrap update` sans erreur ; la compilation Gradle a échoué ici (Maven Central répond 429 depuis le proxy du bac à sable) : à faire par le workflow.
- 3.93 : Word = vrai .docx (`soloDocx`, ZIP sans compression + XML, sans bibliothèque) ; l'ancien .doc HTML est supprimé.

### 3.94 — Vue « barres » (Solo et pointage global) : `barresEntete` / `barresPiste` (segments en %, sans défilement horizontal), choix mémorisé (`soloStyle`, `planningBarres`). Interface seulement.

### 3.95 — Connexion : code entreprise masqué (lu depuis l'e-mail, lien « Entreprise non reconnue ? » en secours, révélé aussi si l'envoi échoue sans code), bouton Google dès l'ouverture (`googleBouton`, seulement si l'identifiant client est réglé). Interface seulement.

### 3.96 — Sijil Solo : onglet Simulation (moteur de DashBoard-Infra), reliquat de départ, solde, fiche de pointage
- Moteur `Simulation` (valider, appliquer, retour, reliquatDetail, prochaineReleve…) copié de `DashBoard-Infra-v2/js/simulation.js` dans `App.html` (test `dev/simulation.test.js`). Page `SoloSimulationPage` : tableaux « Planning actuel / modifié » comme `modif-planning.js` (durées modifiables, « min N », décalage ± jours, écart, retour à la rotation, solde avant → après), frise prévu / modifié, impression de la demande (`soloDemandeHtml`), application et annulation de la dernière modification.
- Solo : `solo_segments` (la rotation repart à une date par un statut : décalages), `solo_modifs` (historique + instantané `avant` pour annuler), `solos.reliquat_depart`. `lettres()` = rotation + décalages + jours modifiés (T/R) ; `compteur()` lit ce planning réel (plus de formule fermée) ; `cumul()` / `solde()` = reliquat de départ + T − CR (congés = R, absences hors calcul). Une nouvelle rotation de départ efface les décalages. Routes `soloSimulation`, `soloSimAppliquer` (écriture, démo refusée), `soloSimAnnuler`. Test : `php tests/solo_sim.php` (32).
- Calendrier : plus de simulation en ligne ; présentation par défaut = frise détaillée (aussi pour 1 mois) ; impression et Word = fiche de pointage de Sijil (`soloFicheModele` / `soloFicheHtml` / `soloDocx`), un mois par page, sans en-tête d'entreprise.
- À faire : porter la simulation à Sijil entreprise (demandes de modification de planning approuvées par le responsable, application par `Cycle.simulate` / corrections).

### 3.97 — Solo : jours écoulés seuls pointés (les futurs : `prevu`, facultatifs, non comptés), accueil compact (`soloRepartition`), impression du mois en cours par défaut, simulation par semaines (fenêtre 1 avant / 7 après, ±7 par période, fériés et Ramadan sous la frise). Interface seulement.

### 3.98 — Demande de modification au format du modèle (en-tête de l'organisme, ville et date, titre encadré, identité avec matricule, deux tableaux, deux signatures) en HTML (impression) et .docx (`soloDemandeHtml` / `soloDemandeDocx`) ; champs de profil `nom_famille`, `matricule`, `fonction`, `ville`, `entete` (4 lignes), `sign_decision`, `sign_avis`. Un modèle réel de client ne va jamais dans le dépôt : seul un jeu fictif est utilisé pour contrôler le rendu.

### 4.0 — Badges du personnel : brique « Badges » de DashBoard-Infra (`public/badges.js`, `qrcode.js` copiés tels quels, chargés à l'ouverture de la page) ; `Badges.php` (personnes visibles, photos de « Mon profil » à la demande, réglages `BADGES_CFG`, historique des numéros `BADGES_HISTO`) ; droit `Agents.acces_badges` : administrateur toujours, responsable d'équipe sauf '0' (vide = accordé, case cochée par défaut). Impression par iframe, 9 badges par feuille A4 recto-verso. Test : `php tests/badges.php` (18).
