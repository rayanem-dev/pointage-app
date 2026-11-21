# Sijil — version PHP / MySQL

Même application que la version Google Apps Script (mêmes écrans, mêmes droits, mêmes règles), pour un hébergement classique :
**PHP 8.1+ et MySQL / MariaDB** (cPanel, o2switch, OVH, serveur dédié…). Une installation peut héberger une ou plusieurs sociétés dans la même base MySQL.

L'interface (`public/app.html`) est **générée à partir de la version Apps Script** : elle parle à `api.php` avec exactement les mêmes appels (`login`, `pointer`, `demandesList`…) que sur Google. Le serveur est réécrit en PHP, module par module (un fichier `.gs` ↔ un fichier `.php`).

## Ce qui est disponible

| | PHP / MySQL |
|---|---|
| Connexion, « Rester connecté », mot de passe oublié (code par e-mail) | ✅ |
| Agents, véhicules, rôles, équipes, accès Setup / exports, comptes client et personnel administratif | ✅ |
| Pointage (T / R / ABS), prévisions par rotation, jours fériés, compléter, pointage automatique (cron) | ✅ |
| Demandes : création, acceptation, regroupement, envoi à la direction, réponse, clôture avec document | ✅ |
| Documents : dépôt en vrac, reconnaissance par nom du fichier, renommage, doublons, conversion image → PDF | ✅ |
| Lecture du contenu des scans (OCR) | ⚙️ si `pdftotext` / `tesseract` sont installés sur le serveur |
| Contrats, fonctions et prix, effectifs, attachements, validation, factures | ✅ |
| Exports Excel et PDF (fiche de pointage, attachement, facture) | ✅ (moteurs internes, sans bibliothèque) |
| Export / import d'un pointage Excel avec ses dépendances, lecture du bordereau (Excel, CSV, PDF/image si OCR) | ✅ |
| Remarques du client, nouveautés, charte, aide, 3 langues, mode sombre | ✅ |
| Sauvegarde / restauration (fichiers JSON dans `data/backups`), remise à zéro | ✅ |
| Documents RH (certificat, attestation, titre de congé) en PDF | ✅ |
| Sauvegarde complète en **fichier** téléchargeable / restaurable (même format que la version Apps Script, documents et logos au choix), export Excel des agents | ✅ |
| Plusieurs sociétés dans la même base (un jeu de tables par société), code entreprise à la connexion, console de l'éditeur (créer / suspendre / supprimer une société, licences, accès support), licence : consultation seule 30 jours puis blocage | ✅ |
| Installation sur l'écran d'accueil (bande « Installer Sijil », HTTPS requis) | ✅ |
| Envoi des e-mails réglé dans la console de l'éditeur (SMTP, mot de passe chiffré, e-mail d'essai) ; `config.php` en secours | ✅ |
| Démonstration publique (entreprise DEMO), demandes d'essai et console Prospects | ✅ |

## Installation (hébergement mutualisé, cPanel)

1. Créez une base MySQL et un utilisateur (cPanel → « Bases de données MySQL »).
2. Envoyez le dossier `php/` sur le serveur. Idéalement le domaine (ou sous-domaine) pointe sur `php/public/`.
   *Si vous ne pouvez publier que `public_html` :* mettez le contenu de `php/public/` dans `public_html/sijil/` et le reste (`src/`, `schema.sql`, `data/`, `config.php`) **à côté** de `public_html` ; créez alors `public_html/sijil/base.txt` contenant le chemin du dossier qui contient `src/` (ex. `/home/monuser/sijil`).
3. Copiez `config.sample.php` en `config.php` et renseignez : base de données, `app_url` (adresse publique, avec `/` final), `mail_from`, `cron_key`.
4. Ouvrez `https://votre-domaine/sijil/install.php` : création des tables et du compte administrateur. **Supprimez ensuite `install.php`.**
5. Tâche planifiée (cPanel → « Tâches cron », toutes les 30 minutes) : `php /home/monuser/sijil/cron.php`
   (ou, sans accès au cron : un service qui appelle `https://votre-domaine/sijil/cron.php?key=<cron_key>` toutes les 30 minutes).
6. Connectez-vous, puis renseignez Setup (prestataire, contrats, rotation) exactement comme sur Apps Script.

Dossiers d'écriture : `data/` (documents déposés, logos, sauvegardes) doit être inscriptible par PHP et **jamais publié** (il contient `.htaccess` qui refuse tout accès). `config.php` ne doit pas être lisible depuis le web.

Extensions PHP nécessaires : `pdo_mysql`, `mbstring`, `zip`, `gd`, `intl` (recommandée). E-mails : réglages SMTP dans la console (Clients → Messagerie), sinon `smtp` de `config.php`, sinon `mail()` du serveur ; le domaine de `mail_from` doit avoir des enregistrements SPF/DKIM pour éviter les spams.

## Plusieurs sociétés dans la même base

Tant que l'annuaire est vide, Sijil fonctionne comme avant : une seule société, sans code. Dès que l'éditeur crée une société (console « Clients », compte administrateur de l'espace principal, connexion avec le code **ADMIN**), l'écran de connexion demande le code entreprise.

- Chaque société a son propre jeu de tables dans la même base (`c_<code>_agents`, `c_<code>_pointage`…) et son dossier de fichiers (`data/files/c_<code>/`). L'espace principal garde les tables sans préfixe : une installation existante devient l'espace principal sans rien migrer.
- L'annuaire (table commune `clients`) donne le statut et la fin de licence de chaque société. Licence expirée : consultation seule 30 jours (lecture et exports, rien à modifier), puis accès bloqué ; société suspendue : accès refusé.
- Lien d'invitation : `https://votre-domaine/sijil/?c=CODE` (le code est proposé à la connexion). `owner_emails` dans `config.php` (facultatif) limite la console à certaines adresses.
- La tâche planifiée (`cron.php`) parcourt chaque société active.
- Test : `SIJIL_CONFIG=… php tests/multi.php` (base de TEST vidée) : isolation des données, licences, sessions, cron, suppression.

## Envoi automatique par GitHub (FTP)

Le dépôt contient `.github/workflows/deploy-php.yml` : GitHub envoie lui-même les fichiers sur l'hébergement (Actions → « Déployer Sijil (PHP / FTP) » → Run workflow).

1. Dans le dépôt GitHub : Settings → Secrets and variables → Actions, créez les secrets `FTP_HOST`, `FTP_USER`, `FTP_PASSWORD`, `FTP_PUBLIC_DIR` (dossier publié, ex. `/public_html/sijil`), `FTP_APP_DIR` (dossier privé hors du site, ex. `/sijil-app`) et `SERVER_APP_PATH` (ce même dossier privé vu par PHP, ex. `/home/moncompte/sijil-app`).
2. Première fois : lancez l'envoi en cochant « envoyer aussi install.php », créez `config.php` dans le dossier privé (modèle : `config.sample.php`), ouvrez `install.php` dans le navigateur, puis supprimez-le.
3. Ensuite : relancez l'envoi à chaque mise à jour, ou créez la variable `SIJIL_PHP_AUTO = 1` pour qu'il parte seul à chaque changement de `php/`.

L'envoi ne supprime rien et ne touche jamais `config.php` ni le contenu de `data/`. Le FTP chiffré (FTPS) est exigé ; si l'hébergeur ne le propose pas, créez la variable `FTP_SECURE = 0` (le mot de passe circule alors en clair).

Vérification après les ajouts récents : `SIJIL_CONFIG=… php tests/smoke-recents.php` (tableau de bord, import d'agents, fiche RH, périmètre, documents RH en PDF, sauvegarde en fichier), sur la base de test remplie par `tests/parity.sh`.

## Mettre à jour depuis la version Apps Script

Quand la version Apps Script change, lisez **`PORT.md`** : régénération de l'interface, du schéma et de la configuration (`node appscript/dev/gen-php.js`), liste des `.gs` modifiés depuis la dernière version portée, puis test de parité (`tests/parity.sh`) qui rejoue ≈180 appels sur les deux versions et compare les réponses.

## Tests

```
SIJIL_CONFIG=/chemin/config-test.php sh tests/parity.sh        # parité avec Apps Script (base de TEST : elle est vidée)
SIJIL_CONFIG=/chemin/config-test.php php tests/unit.php        # tests propres à PHP (exports, cron, sauvegardes, mots de passe…)
```
