# Sijil — consignes pour Claude

**Décision du propriétaire (novembre 2026) : on ne code plus rien pour la version Apps Script. Seule la version PHP / MySQL (`php/`, celle qui est en ligne sur https://sijil.jawladev.com/) évolue. Le pied de page (langue, thème, version, copyright) est la brique `basdepage` de `rayanem-dev/lib` (`php/public/basdepage.js` + `pied.js`, accroché par `window.__sijil` que `appscript/dev/gen-php.js` ajoute à `php/public/app.html`) ; l'ancien pied de page de `App.html` est masqué par `index.php`.**

Répondre en français. Commit et push directement sur `main` (déploiement automatique Apps Script via `.github/workflows/deploy.yml` quand `appscript/**` change). Chaque version : `Config.gs` (VERSION), `Changelog.gs` (Nouveautés publiques ; `# ` = personnel, `§ ` = éditeur), puis `gen-changelog.js`, `gen-version.js`, `gen-i18n.js`, `gen-php.js`, et `node --test dev/*.test.js` dans `appscript/`.

## Le kit commercial comprend la vitrine JawlaDev

Le « kit com » n'est pas seulement le dossier `Kit-Sijil/`. Il a quatre parties, à tenir à jour ensemble à chaque évolution visible de Sijil :

1. **Sources** : `docs/build/` (`content.py` = texte du manuel, `build_manual.py`, `build_deck.py`), `mail/build_mails.py`, captures dans `docs/captures/` (entreprise fictive : `appscript/dev/server.js` fournit le jeu de démonstration, personnel et matériel).
2. **Documents produits** : `docs/Sijil-Manuel.{docx,pdf}`, `docs/Sijil-Presentation.pptx`, `mail/email-*.{html,txt}`.
3. **Livrables** : dossier `kit/` (manuels PDF fr/en/ar, e-mails HTML premier-contact / direction / relance en fr/en/ar, flyer A5 et dépliant A4 avec QR code vers `https://sijil.jawladev.com/`), copiés par le propriétaire ; le dossier `Kit-Sijil/` n'existe plus. **Règles du propriétaire** : aucun numéro de téléphone ni adresse gmail personnelle (contact = `sijil@jawladev.com` et `https://jawladev.com/#contact/sijil`), signature « JawlaDev », aucun nom de client réel, aucune adresse `github.io` ni mention de Google Apps Script, pied de page « © 2026 JawlaDev — Tous droits réservés ».
4. **Vitrine JawlaDev** : n'est plus publiée par GitHub Pages mais par FTPS sur `https://jawladev.com/` (dépôt `rayanem-dev/JawlaDev`, workflow `hebergement.yml`, traité dans une autre session : ne pas y toucher d'ici). Sijil y est décrit par `assets/data.js` (`tagline`, `desc`, `pitch` FR/EN/AR, `points`, `shots`, `releases`), `assets/img/sijil-*.jpg` (1100 px) et `assets/docs/Sijil-Presentation.pptx` ; l'autre session les met à jour à partir des captures et documents produits ici (`images.py` sait aussi les ranger si on lui donne le dossier du dépôt). Les e-mails, le manuel et la présentation pointent vers `https://sijil.jawladev.com/` ; les images des e-mails (`mail/img/`), les captures de l'aide (`help/`), `docs/Sijil-Presentation.pptx` et `docs/Sijil-Manuel.pdf` sont déployés avec le site par `deploy-php.yml`.

Captures : `cd appscript && SIJIL_DATE=2026-10-15T09:00:00 node -r ./dev/freeze-date.js dev/captures.js /tmp/cap` (jeu de démonstration de `dev/server.js`, date figée, Playwright) produit toutes les captures (écrans des 4 rôles, arabe, mode sombre, mobile, aide) ; puis `python3 docs/build/images.py /tmp/cap /home/user/jawladev` les range pour le manuel et la présentation (`docs/captures/`), les e-mails (`mail/img/`, servis par GitHub Pages : ils ne changent chez le lecteur qu'après push), l'aide intégrée (`help/`) et la vitrine. Ne jamais laisser d'anciennes captures : à chaque évolution visible, tout régénérer.

Mettre en avant TOUT ce que le logiciel sait faire (voir `FEATURES` dans `docs/build/content.py`, la diapositive « Tout ce que Sijil sait faire », les e-mails, la fiche JawlaDev) et tenir l'aide intégrée (`appscript/dev/help-data.json`) à jour, en français, anglais et arabe.

Procédure : modifier l'application → régénérer manuel (`python3 docs/build/build_manual.py`, puis PDF avec Chromium depuis `/tmp/manuel.html`), présentation (`build_deck.py`), e-mails (`mail/build_mails.py`) → recopier dans `Kit-Sijil/` → mettre à jour la fiche Sijil de JawlaDev (texte trilingue, captures, `.pptx`, note de version, `version.json`) → vérifier que `assets/data.js` se charge → pousser les deux dépôts.

Positionnement à reprendre partout : « Gestion du temps de travail qui prend en charge les rotations ; gère la mise à disposition du personnel et du matériel de prestation de services, de A à Z : du bordereau des prix jusqu'à l'attachement et à la facture. » La facturation est un module que l'administrateur active ou désactive (Setup → Contrat). Le matériel (camion 2,5 tonnes, rétrochargeur, véhicule 4x4…) est pointé comme le personnel.

## Documents : lecture et renommage sur le poste

- Le moteur de reconnaissance (`appscript/dev/autodetect-renommage.js`) est la copie telle quelle de la brique `rayanem-dev/lib` → `_autodetect-renommage` ; la lecture locale (pdf.js, Tesseract, renommage sur place, .zip) est `appscript/dev/local.js`. `node dev/gen-detecter.js` produit `Detecter.html` (inclus par `Index.html`, listé dans `files.json`). Toute correction de reconnaissance dans `Documents.gs` (et `php/src/Documents.php`) est reportée dans la brique `lib` (puis recopiée ici), pour que Sijil et le portail restent identiques.
- La case « Lire et renommer les fichiers sur mon PC » est cochée par défaut ; la case « Reconnaître l'agent automatiquement » envoie `auto_agent:false` à `depotAdd` quand elle est décochée. L'étape suivante est inchangée : liste « À vérifier avant envoi » puis envoi vers l'espace des agents.
- `showDirectoryPicker` est refusé dans l'iframe d'Apps Script : le renommage sur place peut échouer (message clair, repli sur l'archive .zip). Dans le bac à sable, pdf.js se teste en interceptant les URL cdnjs (voir `dev/e2e-demo.js`).

## Import des agents et fiche RH

- `appscript/AgentsImport.gs` (miroir `php/src/AgentsImport.php`) : `agentsImportAnalyser` (rien n'est écrit) puis `agentsImportAppliquer`, et `ficheRhGet` / `ficheRhSave`. Tout est réservé à l'administrateur (rôle vérifié dans le dispatcher ET dans le module).
- La fiche RH (table `FichesRH`) contient des données personnelles sensibles : jamais renvoyée par `agentsManage` ni par un autre appel, jamais dans un e-mail, jamais dans un jeu d'essai ou une capture (entreprise et personnes fictives uniquement). Un fichier RH envoyé par l'utilisateur ne va jamais dans le dépôt.
- Version PHP : une installation existante doit créer la table `FichesRH` (voir `php/schema.sql`).

## Documents RH préremplis

- `appscript/Modeles.gs` : `modeleDonnees` (champs proposés), `modeleApercu` (HTML) et `modeleGenerer` (HTML → PDF par `Blob.getAs`, puis `Documents.upload` : le PDF est nommé et rangé comme un dépôt). Types : `certificat_travail`, `attestation_travail`, `titre_conge`. Un nouveau modèle = une entrée dans `TYPES` et `CHAMPS`, sa mise en page dans `page()`, ses libellés dans `MODELE_LIB` (App.html).
- Droit : administrateur, ou responsable d'équipe avec la case `acces_rh` (colonne de `Agents`, accordée par l'administrateur), pour les agents qu'il voit. Les données de la fiche RH ne sortent que par là.
- Les modèles viennent de documents réels de clients : ne jamais mettre ces documents ni leurs données dans le dépôt, les tests ou les captures.
- Porté en PHP (`php/src/Modeles.php` + `ModelePdf.php`, PDF dessiné sans bibliothèque) : toute modification de mise en page ou de champs se reporte dans les trois (`Modeles.gs`, `Modeles.php`, `ModelePdf.php`) ; `php tests/smoke-recents.php` génère les trois PDF dans le dossier temporaire pour contrôle visuel (`pdftoppm`).

## Démonstration (essai public) et parcours de test

- **Parcours de vente unique (décision du propriétaire, 22/12/2026)** : plus aucune démo ni formulaire d'essai sur la page publique de Sijil. Un seul petit lien « Pas encore client ? Essayer gratuitement » mène à `https://jawladev.com/#sijil/essai` (le visiteur s'y enregistre, puis reçoit le lien de la démo). La démo elle-même (`?c=DEMO`, demo / demo) reste ouverte pour ce lien. Le kit commercial pointe vers `https://jawladev.com/#sijil`.

- **Sijil Solo (en cours, fermé par défaut : `solo_actif` dans `config.php`)** : espace gratuit d'une personne seule dans le même logiciel (rotation, calendrier, congés, événements personnels). Code : `php/src/EmailEspaces.php` (où est une adresse ?), `SoloAcces.php` (lien de confirmation, démo), `SoloEspace.php` (comptes, calendrier, dormants, sauvegarde « SOLO »), `SoloTransfert.php` (récupérer son espace chez une entreprise, passage au payant) ; écrans `renderSolo` dans `App.html` ; notes dans `php/PORT.md` (3.75 à 3.84) et marche à suivre d'ouverture dans `php/SOLO.md` (interrupteur dans la console de l'éditeur, Vitrine → Abonnés) ; tests `php/tests/{emailespaces,solo_acces,solo_espace,solo_vie,solo_transfert,solo_demo,solo_ouverture,solo_google,solo_profil}.php`. Règles : l'entreprise a toujours priorité sur le solo ; jamais de fusion automatique ; aucun appel d'entreprise n'est ouvert à une session solo (`'solo' => true` obligatoire sur l'appel) ; les événements et congés personnels ne passent jamais chez l'entreprise. Démo solo : `?solo=demo` (lecture seule), à envoyer après inscription comme la démo d'entreprise, jamais affichée sur la page publique. Le kit commercial devra présenter Sijil Solo à la régénération finale.
- **Entreprise DEMO** (`appscript/Demo.gs`) : identifiant `demo`, mot de passe `demo` (comptes `demo-chef`, `demo-agent`, `demo-client`), données fictives relatives à la date du jour, remise à zéro chaque nuit par la tâche planifiée (`Auto.run` → `Demo.tick`). Créée / remise à zéro par l'éditeur : Clients → Démonstration. Protections : aucun e-mail réel (`Mail.send`), mot de passe, vidage et sauvegarde verrouillés (`Demo.blocked`), dépôts limités (`Demo.checkUpload`). Tout nouveau point d'entrée de fichier ou d'e-mail doit respecter ces règles. Lien d'essai : `https://rayanem-dev.github.io/pointage-app/?c=DEMO`.
- **Parcours complet dans un navigateur** : `cd appscript && SIJIL_DEMO=1 node dev/e2e-demo.js /tmp/e2e` (entre avec demo / demo, teste tous les onglets des 4 profils, relève erreurs JavaScript et appels refusés). À rejouer après toute évolution de l'interface ; corriger les défauts trouvés.
- **Captures de la démonstration** : `SIJIL_DEMO=1 SIJIL_DATE=… node -r ./dev/freeze-date.js dev/captures.js /tmp/cap` (écran d'essai, bandeau, aide), en plus des captures habituelles.
- Python : si `PIL` plante, `python3 -m pip install --target /tmp/pylibs pillow python-docx python-pptx` puis `PYTHONPATH=/tmp/pylibs`.
- Travailler sur la branche `main` (la branche de session peut contenir un ancien état).

## Version PHP / MySQL (`php/`)

MariaDB s'installe dans le bac à sable (`apt-get update && apt-get install -y mariadb-server`, puis `mariadbd --user=mysql --bind-address=127.0.0.1 &`, base et utilisateur de test, `/tmp/sijil_test_config.php`). Après la parité, `php tests/smoke-recents.php` vérifie les modules que le scénario ne couvre pas. Envoi sur l'hébergement : `.github/workflows/deploy-php.yml` (FTP, secrets du dépôt ; ne jamais demander les accès dans la conversation).

Reflète la version Apps Script : après chaque changement de `appscript/`, régénérer (`node appscript/dev/gen-php.js`), reporter à la main la logique dans `php/src/` et rejouer la parité (`SIJIL_CONFIG=/tmp/sijil_test_config.php sh php/tests/parity.sh`, MariaDB local à démarrer).

## Migration vers jawladev.com : phase commerciale (à faire dans cette session)

**Décisions du propriétaire (novembre 2026).** Tout le code reste sur GitHub, en dépôt **privé** (à la fin de la migration, le propriétaire passe lui-même chaque dépôt de public à privé : ne le fais pas). Plus aucun site n'est servi par GitHub Pages : tout est publié sur l'hébergement **jawladev.com** par FTPS depuis un workflow GitHub Actions, avec des secrets GitHub (Settings → Secrets and variables → Actions). La vitrine commerciale est `https://jawladev.com/` (dépôt `rayanem-dev/JawlaDev`, traité dans une autre session : ne pas y toucher d'ici). Adresse de chaque application : `https://<nom>.jawladev.com/` (un sous-domaine par application).

**Contrat avec la vitrine** (à respecter pour que la vitrine puisse afficher et ouvrir cette appli) :
1. Le site répond en HTTPS sur son adresse `https://<nom>.jawladev.com/`.
2. À la racine du site publié : `version.json` (`{"version":"…"}`, toujours égal à la version courante) et `icon-512.png`.
3. `.htaccess` à la racine : HTTPS obligatoire, `Cache-Control: no-cache` sur `index.html`, `sw.js`, `version.json` et `manifest.json`, et `Access-Control-Allow-Origin: https://jawladev.com` sur `version.json` (sinon la vitrine ne peut pas lire la version). Modèle : `rayanem-dev/lib` → `hebergement/`.
4. **Aucune adresse `github.io` ni `raw.githubusercontent.com`** dans l'application, les e-mails, le kit commercial (manuel, présentation, flyers, QR codes) ni les liens du pied de page (le mot « JawlaDev » du copyright mène à `https://jawladev.com/` : recopier la brique `basdepage` à jour depuis `rayanem-dev/lib`, elle est déjà corrigée).
5. Une **démonstration en un clic** comme Sijil (identifiant `demo`, mot de passe `demo`, données fictives relatives à la date du jour, remise à zéro chaque nuit) et une page publique « essai gratuit » ; aucune donnée réelle dans la démo.
6. Un **parcours de test complet** (tous les écrans de tous les profils, FR / AR / EN, clair / sombre, mobile, zéro erreur JavaScript, zéro appel refusé), à rejouer après chaque correction.
7. Quand tout est vérifié : annoncer au propriétaire « prête pour la vitrine » avec l'adresse, la version et les captures. La vitrine ne bascule une appli en ligne qu'après cette annonce et une vérification de l'adresse.

**Ensuite (affinage)** : traductions (FR / AR / EN complètes, relues), kit commercial à jour (manuel, présentation, e-mails, flyer, dépliant, avec les adresses définitives et le QR code vers l'adresse `.jawladev.com`), kit réseaux sociaux si le propriétaire le demande.

### Spécifique à Sijil
- Déjà en ligne (version PHP / MySQL, workflow manuel `deploy-php.yml`, adresse actuelle `https://jawladev.com/sijil/`). Le propriétaire a choisi des **sous-domaines partout** : prévoir `https://sijil.jawladev.com/` (créer le sous-domaine, adapter `FTP_PUBLIC_DIR` / `FTP_APP_DIR`, installer, garder une redirection permanente de `/sijil/` vers le sous-domaine) ; tant que la bascule n'est pas faite, la vitrine ouvre `jawladev.com/sijil/`. Dire au propriétaire laquelle des deux adresses est la bonne avant de refaire les liens du kit.
- (FAIT 3.54.0 : adresse retenue `https://sijil.jawladev.com/`) Remplacer les adresses `rayanem-dev.github.io/pointage-app/` et `rayanem-dev.github.io/JawlaDev/` : `mail/build_mails.py` (`BASE`, `APP`), `mail/email-presentation.txt` et `.html`, `confidentialite.html`, kit (`docs/build/`, `Kit-Sijil/`), puis régénérer les e-mails, le manuel et la présentation.
- (FAIT) La section « Vitrine JawlaDev » plus haut est périmée : la vitrine n'est plus publiée par GitHub Pages mais par FTPS sur `jawladev.com` (dépôt `rayanem-dev/JawlaDev`, branche de travail, workflow `hebergement.yml`). Corriger ce texte.
- `version.json` publié à côté de l'application (`/sijil/version.json` : même origine que la vitrine, pas de réglage CORS nécessaire tant que l'adresse reste sur `jawladev.com`).
- Le dépôt est déjà privé. Rejouer le parcours `SIJIL_DEMO=1 node dev/e2e-demo.js` après les changements.
