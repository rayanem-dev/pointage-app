# Historique des versions

© 2026 JawlaDev — Tous droits réservés

## 4.0.0 — 2026-12-26 — Badges du personnel

- Nouvel onglet « Badges » pour l'administrateur et, si la case est cochée (elle l'est par défaut), pour chaque responsable d'équipe : on coche les personnes, on corrige au besoin les noms, on imprime 9 badges par feuille A4 en recto-verso, avec la photo choisie dans « Mon profil » et un QR code.
- Chaque badge reçoit un numéro de l'année (« NOM DE L'ENTREPRISE-BADGE N° 01/2026 ») qui est conservé s'il est réimprimé ; l'administrateur règle le titre, la couleur, le QR code, la photo et le calage de l'imprimante, imprime la page de calage et télécharge l'historique.
- Dans la fiche d'un responsable d'équipe : case « Préparer et imprimer les badges de son équipe ».

## 3.99.0 — 2026-12-25 — Solo : mois en cours et simulation plus lisible

- Sijil Solo s'ouvre sur le mois en cours, avec les flèches pour avancer ou reculer, le bouton Aujourd'hui et le choix 1 mois, 3 mois, 6 mois ou 1 an.
- Simulation : la frise prévu / modifié est placée en haut et reste visible pendant qu'on règle les durées en dessous ; les dates de début de chaque période sont écrites sous la frise, en rouge quand elles changent.

## 3.98.0 — 2026-12-25 — Solo : demande de modification au format du modèle

- Sijil Solo : la demande de modification de planning (impression et Word .docx) suit le modèle : en-tête de l'organisme en haut à gauche, ville et date à droite, titre encadré, nom, prénom, matricule, fonction, division, motif, tableaux « planning actuel » et « planning modifié » (écart et reprise de la rotation), signatures. Tout ce qui n'est pas renseigné reste vierge.
- Mon profil : nom, matricule, fonction, ville, en-tête de l'organisme (4 lignes) et libellés des deux signatures ; ils se retrouvent aussi en haut de la fiche de pointage.

## 3.97.0 — 2026-12-25 — Solo : jours pointés, accueil, simulation par semaines

- Sijil Solo suit les règles de Sijil : seuls les jours écoulés sont pointés (couleurs pleines) ; les jours à venir sont prévus (teintes claires, affichage facultatif) et ne sont jamais comptés.
- Accueil plus compact : la situation du jour, des chiffres homogènes et une barre par mois ; le choix de la période, de la présentation et l'impression sont sous la frise (le bouton Simulation n'y est plus : l'onglet suffit).
- Impression et Word : par défaut le mois en cours, ou toute la période affichée au choix.
- Simulation : −7 / +7 jours sur chaque période, fenêtre réglable en semaines (1 semaine avant et 7 après par défaut, avec ajout ou retrait de semaines), dates des semaines, jours fériés nationaux et religieux et Ramadan affichés sous la frise.

## 3.96.0 — 2026-12-25 — Sijil Solo : onglet Simulation

- Sijil Solo : nouvel onglet « Simulation » (moteur de DashBoard-Infra) : on choisit où commence le changement (cette rotation, la prochaine, une date), on change la durée des rotations ou on décale la relève d'une semaine, les dates se recalculent, le solde et le retour à la rotation habituelle sont indiqués, et le planning prévu est comparé au planning modifié.
- La demande de modification s'imprime comme dans DashBoard-Infra (planning actuel / modifié, écart, signatures) ; on peut aussi appliquer la modification à son planning et annuler la dernière.
- Mon profil : reliquat de départ (jours travaillés moins jours de congé au départ) ; le solde (T − CR) s'affiche dans le calendrier.
- L'affichage par défaut est la frise détaillée ; l'impression et le Word reprennent la fiche de pointage de Sijil (T, CR, ABS, ΣT, ΣCR, ΣABS, solde), sans en-tête d'entreprise.

## 3.95.0 — 2026-12-24 — Connexion simplifiée

- Écran de connexion : plus de code entreprise à saisir, l'entreprise est reconnue à partir de l'adresse e-mail ; le champ n'apparaît qu'en cas de besoin (lien « Entreprise non reconnue ? »).
- Le bouton de connexion rapide est visible dès l'ouverture de l'écran, sans saisir d'adresse (quand il est activé).

## 3.94.0 — 2026-12-24 — Vue en barres

- Nouvelle présentation « Barres » : le planning s'étale sur toute la largeur de l'écran, sans défilement horizontal, avec les mois et les jours fériés en haut et la ligne d'aujourd'hui. Elle est disponible dans Sijil Solo (3 et 6 mois, avec les jours restants) et dans le pointage global (3 mois, 6 mois, 1 an), à côté des calendriers et de la frise détaillée.
- Sijil Solo : on choisit entre « Calendriers », « Barres » et « Frise détaillée » ; le choix est mémorisé.

## 3.93.1 — 2026-12-24 — Sijil Solo : vue 6 mois sans défilement

- Sijil Solo : la vue 6 mois affiche six petits calendriers côte à côte (deux colonnes sur téléphone, trois sur écran large), sans défilement horizontal.

## 3.93.0 — 2026-12-24 — Sijil Solo : vrai fichier Word

- Sijil Solo : le bouton « Word (.docx) » produit un vrai document Word (calendriers colorés, jours fériés, Ramadan, totaux), sans en-tête d'entreprise.

## 3.92.0 — 2026-12-24 — Préparation de l'application Android

- L'application Android de Sijil (Sijil et Sijil Solo dans le même paquet) est en préparation : elle ouvrira la même application en plein écran sur le téléphone.

## 3.91.0 — 2026-12-24 — Sijil Solo : frise 3 et 6 mois, Ramadan, simulation, impression

- Sijil Solo : les vues 3 et 6 mois reprennent la frise de Sijil (un jour par colonne, défilement sur téléphone, démarrage sur aujourd'hui).
- Le mois de Ramadan est signalé (trait doré et bandeau) et les jours fériés nationaux (violet) et religieux (turquoise) sont mis en évidence, avec leur nom.
- Touchez un jour pour modifier votre pointage (travail, repos, absence) ou revenir à la rotation prévue ; le calendrier se met à jour tout seul chaque jour, sans rien programmer.
- Mode Simulation : essayez des changements sans rien enregistrer, les totaux se recalculent.
- Imprimer / PDF et Word : document sans en-tête d'entreprise ; votre entreprise et votre département (facultatifs, dans Mon profil) y figurent si vous les renseignez.

## 3.90.0 — 2026-12-24 — Sijil Solo : mot de passe facultatif

- Sijil Solo : vous pouvez définir un code secret personnel dans « Mon compte » pour entrer plus vite. Il reste facultatif : le lien de confirmation reçu par e-mail fonctionne toujours, et permet d'en choisir un nouveau si vous l'oubliez.

## 3.89.0 — 2026-12-24 — Accueil de l'agent : bilan en graphiques

- L'accueil de l'agent affiche un bilan du mois : anneau de répartition (travail, congé, absence, non pointés), tuiles de chiffres, solde coloré et barre cumulée travail / congé depuis le début.

## 3.88.1 — 2026-12-24 — Sijil Solo : rotation 28/28 par défaut

- Sijil Solo : la rotation proposée au départ est 28 jours de travail / 28 jours de repos (modifiable).

## 3.88.0 — 2026-12-24 — Sijil Solo : vue 3 et 6 mois, jauges

- Sijil Solo : choisissez d'afficher 1, 3 ou 6 mois de calendrier d'un coup, avec la rotation, les congés, les fériés et les événements.
- Une jauge en anneau montre l'avancement de la période en cours, une seconde la part de jours au travail ; des tuiles comptent les jours de travail, de maison, de congé et fériés sur la période affichée.
- Un graphique en barres compare les mois (travail, maison, congé) quand 3 ou 6 mois sont affichés ; le prochain congé et le prochain événement sont rappelés.

## 3.87.0 — 2026-12-24 — Mon profil

- Chaque personne a une pastille en haut de l'écran (sa photo, sinon son initiale) qui ouvre « Mon profil » : photo, nom, date de naissance et reliquat de départ.
- L'agent et le responsable ne modifient pas ces informations eux-mêmes : « Demander une régularisation » envoie une demande à leur responsable, qui corrige.
- Le reliquat de départ (jours travaillés moins jours de congé au départ) est fixé par l'entreprise dans la fiche de l'agent ; Sijil continue le calcul du solde à partir de là.

## 3.85.0 — 2026-12-24 — Connexion plus claire

- Écran de connexion : dès que l'adresse e-mail est saisie, le champ « Code entreprise » est grisé quand l'entreprise est reconnue, et masqué (avec le mot de passe) quand l'adresse n'appartient à aucune entreprise : il ne reste que ce qui est utile.

## 3.83.0 — 2026-12-23 — Assistant Naïm

- Un bouton rond en bas à gauche ouvre Naïm, l'assistant automatique de JawlaDev : posez une question sur l'utilisation de Sijil, il répond avec les textes de l'aide (français, anglais, arabe). N'y écrivez pas de données personnelles.

## 3.82.0 — 2026-12-22 — Aide : liens directs

- L'aide s'ouvre directement sur l'entrée demandée par un lien (sijil.jawladev.com/#/aide/…), par exemple depuis l'assistant Naïm de JawlaDev.

## 3.76.0 — 2026-12-22 — Connexion : l'adresse e-mail oriente vers la bonne entreprise

- Écran de connexion : dès que l'adresse e-mail est saisie, l'entreprise correspondante est reconnue et son code est complété ; si l'adresse est enregistrée chez plusieurs entreprises, ou seulement chez une entreprise suspendue ou échue, un message clair l'indique.

## 3.75.1 — 2026-12-22 — Essai gratuit : un seul parcours

- Sous la connexion, le formulaire de demande d'essai est remplacé par un petit lien « Pas encore client ? Essayer gratuitement » : le visiteur s'enregistre sur la fiche de Sijil, puis reçoit le lien de la démonstration.

## 3.74.6 — 2026-12-22 — Pastille « Installer » mieux placée

- La pastille « Installer » se place d'elle-même dans un coin libre, sans jamais recouvrir le menu ni les boutons de langue et de thème, en français comme en arabe.

## 3.74.5 — 2026-12-20 — Décor de saison plus présent, pastille déplacée

- Le décor de saison montre aussi, une fois connecté, une ligne de vœux et un voile de neige ou d'étoiles très léger.
- La pastille « Installer » passe en bas à gauche : elle ne masque plus le menu du haut.

## 3.74.4 — 2026-12-20 — Thème de saison

- Un décor discret suit les fêtes (guirlande, neige légère, croissant et étoiles, vœux en français, anglais et arabe) : complet sur l'écran de connexion, réduit à une fine guirlande une fois connecté.

## 3.74.3 — 2026-12-19 — Pastille « Installer »

- Installation sur l'écran d'accueil : le bandeau devient une pastille « Installer » avec l'icône de Sijil, en haut de l'écran ; un clic installe l'application (ou indique comment faire sur iPhone et autres navigateurs). Elle disparaît une fois l'application installée.

## 3.74.1 — 2026-12-12 — Écran de connexion

- Écran de connexion : plus d'identifiants d'essai affichés ; un lien « Demander une évaluation ou une démonstration » renvoie vers la page de demande.

## 3.73.0 — 2026-12-12 — Liens d'accès : adresse définitive et code entreprise

- Les e-mails d'accès et de notification contiennent maintenant l'adresse définitive https://sijil.jawladev.com/ avec le code de l'entreprise (?c=CODE) : le code est déjà rempli à l'ouverture, et le message le rappelle.
- L'ancienne adresse jawladev.com/sijil/ redirige automatiquement vers sijil.jawladev.com en gardant le code, ce qui évite de confondre l'application avec celle de la vitrine sur le téléphone.

## 3.68.1 — 2026-12-11 — Écran de connexion : thème et police

- « سجل » suit le thème jour / nuit (brun foncé le jour, or clair la nuit) et le nom de l'entreprise sur l'écran de connexion prend la police de la barre du haut.

## 3.68.0 — 2026-12-11 — Sauvegardes chiffrées, chaque nuit, restauration protégée

- Les données de chaque espace sont sauvegardées chaque nuit : on garde 7 jours, puis la dernière de chaque mois pendant 12 mois. Les sauvegardes sont chiffrées, et la restauration refuse tout fichier qui ne vient pas de l'espace où l'on se trouve ; il faut retaper le nom de l'espace, et une copie de l'état précédent est faite juste avant.

## 3.67.0 — 2026-12-11 — Écran d'accueil et installation

- Écran de connexion : « سجل » en calligraphie arabe ancienne (ruqʿa) au centre, avec son ornement, en clair comme en sombre.
- Installation sur l'écran d'accueil : le bandeau « Installer Sijil » reste visible tant que l'application n'est pas installée, en français, anglais et arabe. Quand le navigateur ne propose rien, il indique « Menu du navigateur → Installer l'application » ; sur iPhone, la marche à suivre dans Safari. Une fois installée, il disparaît.

## 3.66.1 — 2026-12-11 — Sauvegardes : règle alignée sur JawlaDev

- Les sauvegardes enregistrées sur le site sont limitées à 7, plus 3 faites automatiquement « avant restauration » ; les plus anciennes sont supprimées automatiquement, jamais une sauvegarde de moins de 7 jours.

## 3.66.0 — 2026-12-11 — Restauration sécurisée et espace toujours visible

- Restaurer une sauvegarde en fichier vérifie maintenant qu'elle vient bien de l'espace où l'on se trouve : un fichier d'une autre entreprise est refusé, sauf si l'on tape le code de l'espace actuel pour confirmer.

## 3.65.0 — 2026-12-11 — Connexion : l'entreprise se détecte toute seule

- Connexion et mot de passe oublié : en tapant le code ou le nom de l'entreprise (avec ou sans « SARL », accents et majuscules ignorés), le code est complété dès la troisième lettre si une seule entreprise correspond, et son nom s'affiche. Aucune liste d'entreprises n'est jamais montrée.
- Téléphone : les formulaires (nouvel agent…) s'affichent un champ par ligne et ne dépassent plus de l'écran.

## 3.64.0 — 2026-12-11 — Supprimer un compte

- Agents : l'administrateur peut supprimer définitivement un compte (agent, responsable ou client) une fois qu'il est désactivé. Son pointage, ses documents et son dossier sont effacés avec lui ; il faut taper SUPPRIMER pour confirmer. On ne peut pas supprimer son propre compte.

## 3.63.0 — 2026-12-10 — Fiche agent : tout sur une personne

- Un clic sur le nom d'un agent (pointage global, liste des agents, dossiers) ouvre sa fiche : poste, contrat et rotation, pointage du mois avec totaux, cumuls et solde, dossier administratif (validation des pièces sur place), demandes, documents et fiche RH.
- Chacun ne voit que ce qui le concerne : le client voit le poste, le pointage et le dossier administratif en lecture seule, sans demandes ni documents ni fiche RH ; le responsable d'équipe voit son groupe, le dossier seulement avec la case « Établir les documents RH » ; la fiche RH reste réservée à l'administrateur.

## 3.62.0 — 2026-12-10 — L'agent dépose ses pièces, avec validation

- Dossier administratif : l'agent envoie lui-même ses pièces depuis « Mon dossier » (photo ou scan, converti en PDF). Une pièce déposée par l'agent est « à vérifier » : son employeur la valide, ou la refuse en donnant le motif, que l'agent voit pour la renvoyer. Seules les pièces validées comptent dans la complétude du dossier ; l'agent peut retirer ses dépôts tant qu'ils ne sont pas validés.
- Le tableau de bord indique le nombre de pièces à valider, et la liste des dossiers peut être filtrée sur ces pièces.

## 3.61.0 — 2026-12-10 — Dossier administratif : liste officielle des pièces

- Le dossier administratif de l'agent reprend la liste réelle des pièces à fournir : demande d'emploi manuscrite, CV signé, diplôme certifié conforme, attestations de travail, carte d'identité, extrait de naissance, fiche familiale (agents mariés), certificat de résidence, casier judiciaire (moins de 3 mois), service national, ANEM, attestation CNAS, RIB / CCP, certificat médical et photo. Une seule pièce par type suffit.

## 3.60.1 — 2026-12-10 — Vocabulaire : prestataire et employeur

- L'onglet « Prestataire / employeur (mon entreprise) » et le texte du dossier administratif rappellent que le prestataire est aussi l'employeur des agents ; le mot « prestataire » reste utilisé pour le contrat, l'attachement et la facture.

## 3.59.0 — 2026-12-10 — Mise en route guidée

- Tableau de bord de l'administrateur : une checklist « Mise en route » de 7 étapes (prestataire et client, contrat et bordereau, personnel et matériel, affectations, responsables d'équipe, premier pointage, premier attachement). Chaque étape se coche toute seule dès que les informations sont saisies, et un bouton ouvre directement le bon écran. Elle disparaît quand tout est fait.

## 3.58.0 — 2026-12-10 — Dossier administratif de l'agent

- Nouvel espace « Dossiers agents » (« Mon dossier » pour l'agent) : le dossier scanné de chaque agent (pièce d'identité, extrait de naissance, photo, diplômes, permis, certificat médical, RIB / CCP, carte CNAS…), distinct des documents produits par Sijil. La liste des pièces obligatoires manquantes et des pièces expirées s'affiche pour chaque agent, avec un filtre sur les dossiers incomplets.
- Confidentialité : l'agent ne voit que son propre dossier ; le prestataire (administrateur) et le client du contrat le consultent en lecture seule ; un responsable d'équipe n'y accède que si l'administrateur lui accorde la case « Établir les documents RH ». Les fichiers ne sont jamais envoyés par e-mail.

## 3.54.0 — 2026-11-21 — Totaux cumulés, statistiques du mois, postes à la demande

- Pointage global et fiche de pointage (Excel / PDF) : totaux T, CR, ABS du mois, totaux cumulés depuis le début (ΣT, ΣCR, ΣABS) et Solde, avec une ligne Total en bas. À l'écran, les totaux restent visibles à droite.
- Tableau de bord : bloc « Ce mois-ci » (jours en poste, repos, absences, taux de présence) et statistiques plus sobres.

## 3.51.0 — 2026-11-16 — Tableau de bord selon votre rôle

- Le client arrive sur un tableau de bord : personnel en poste, en repos et absent aujourd'hui, matériel en service, présence des 14 derniers jours, effectif par fonction, échéance du contrat et dernier attachement validé.

## 3.46.0 — 2026-11-08 — Licence : avertissement et consultation seule

- Quand la licence arrive à sa fin, l'administrateur est prévenu 15 jours avant par un bandeau. Après la date de fin, l'entreprise passe en consultation seule pendant 30 jours : on peut tout voir et exporter, mais rien modifier. Ensuite l'accès est bloqué jusqu'au renouvellement.

## 3.44.0 — 2026-11-02 — Suivi des demandes en un coup d'œil et démonstration

- Chaque demande affiche son avancement en jauge : Reçue, Direction, Réponse, Clôturée. Les longues phrases ont disparu : on voit d'un coup d'œil où en est la demande.

## 3.43.0 — 2026-10-28 — Aide enrichie

- L'aide explique maintenant le matériel mis à disposition (camions, engins, 4x4) et son pointage, les demandes groupées pour l'équipe, et les captures d'écran sont toutes renouvelées.

## 3.42.1 — 2026-10-28 — Un mot en trop corrigé

- Sur certaines pages (par exemple « Mes documents » de l'agent), le mot « null » s'affichait sous le titre : il a disparu.

## 3.37.0 — 2026-10-19 — Aide illustrée

- La page « Aide » est illustrée par des captures d'écran (données fictives) : connexion, accueil de l'agent, pointage, demandes, documents, exports, réglages et vue du client. Cliquez sur une image pour l'agrandir.

## 3.36.0 — 2026-10-15 — Carte « Aujourd'hui » plus claire

- Sur l'accueil, la carte « Aujourd'hui » montre d'un coup d'œil où vous en êtes : un cercle avec les jours restants, la mention « Au travail · jour 4/28 » ou « En congé », une phrase claire, une barre de progression, les dates de début et du prochain changement, et votre solde à la reprise.

## 3.35.0 — 2026-10-11 — Suivi et clôture des demandes

- Chaque demande affiche son avancement : reçue, transmise à la direction, réponse, clôturée. L'agent suit ses propres demandes et retrouve, une fois la demande clôturée, le document remis.

## 3.33.0 — 2026-10-08 — Signature JawlaDev

- Le pied de page, la page d'accueil, la confidentialité et les e-mails portent la mention « © 2026 JawlaDev — Tous droits réservés », avec un lien vers le portfolio JawlaDev (ouvert dans un nouvel onglet).

## 3.31.2 — 2026-10-08 — Page d'accueil épurée

- La page d'accueil (avant l'ouverture de l'application) n'affiche plus l'adresse technique ni le long texte d'aide à l'installation : le bouton « Ouvrir l'application » suffit.

## 3.31.0 — 2026-10-06 — E-mails aux couleurs de Sijil

- Tous les e-mails de Sijil (accès, nouveau document, demandes, remarques, code de réinitialisation) ont maintenant un en-tête avec le logo et les couleurs de Sijil, un bouton pour ouvrir l'application et un pied de page.

## 3.29.5 — 2026-10-06 — Dates toujours visibles dans la grille de pointage

- Dans le pointage global, la ligne des dates et des jours reste toujours visible quand on descend dans la grille, y compris la colonne d'aujourd'hui.

## 3.27.0 — 2026-10-05 — Modifier ou annuler une demande

- Un agent peut supprimer sa propre demande tant qu'elle est en attente.

## 3.25.1 — 2026-10-04 — Actualiser les données

- Un lien « ↻ Actualiser » en bas de page relit les données à jour.

## 3.24.1 — 2026-10-04 — Notifications de documents fiabilisées

- Le « Nouveau » des documents est conservé par Sijil jusqu'à ce que l'agent ouvre sa liste : il s'affiche même si l'agent se connecte plus tard, sur n'importe quel appareil.

## 3.19.0 — 2026-10-03 — Remarques des agents sur leur pointage

- Un agent peut laisser une remarque sur son propre pointage : son responsable d'équipe est prévenu et peut lui répondre.

## 3.18.0 — 2026-10-03 — Responsable d'équipe

- Le « chef de groupe » devient « responsable d'équipe » partout dans l'application, l'aide et les documents.

## 3.14.0 — 2026-10-03 — Listes triées par ordre alphabétique

- Les agents sont classés par ordre alphabétique partout (pointage, gestion, documents).

## 3.12.0 — 2026-10-03 — Mot de passe oublié et reconnexion automatique

- « Mot de passe oublié ? » sur la page de connexion : un code à 6 chiffres est envoyé par e-mail (valable 30 minutes) pour choisir un nouveau mot de passe.
- Case « Rester connecté » : sur l'appareil, Sijil vous reconnecte tout seul pendant 30 jours, sans retaper le mot de passe. « Déconnexion » ou un changement de mot de passe l'annule.
- Les sélecteurs de langue et de mode sombre, en bas à droite, sont alignés.

## 3.11.0 — 2026-10-02 — Aide intégrée

- Nouvel onglet « Aide » : le mode d'emploi de Sijil, expliqué simplement pour chaque profil (agent, responsable d’équipe, administrateur, client), avec une recherche.
- L'aide existe en français, en arabe et en anglais.

## 3.9.0 — 2026-10-02 — Compte client, remarques et durée du contrat

- Le client peut laisser une remarque sur n'importe quel jour du pointage. Le responsable d’équipe est prévenu, répond, et le client voit la réponse.

## 3.8.0 — 2026-10-02 — Vues 3 mois, 6 mois, 1 an et jours fériés

- Le pointage global peut s'afficher sur 3 mois, 6 mois ou 1 an, avec les mêmes couleurs que le mois. Le jour d'aujourd'hui est repéré.
- Les jours fériés algériens sont visibles dans toutes les vues : fêtes nationales et fêtes religieuses. Les dates religieuses sont estimées : un jour d'écart est possible.

## 3.7.0 — 2026-10-02 — Pages plus rapides

- L'application s'ouvre et change de page plus vite.

## 3.6.0 — 2026-10-02 — Solde au départ et pointage de l'agent

- Sur l'accueil de l'agent : le solde (T − CR) que l'agent aura le jour de son départ en congé, ou de sa reprise.
- Nouvel onglet « Mon pointage » : l'agent consulte son propre pointage sur 1 mois, 3 mois, 6 mois ou 1 an.
- Les demandes de congé affichent les dates demandées et la date de reprise prévue.

## 3.5.0 — 2026-10-02 — Pastilles et notifications

- Une pastille sur « Mes documents » indique les nouveaux documents. Un message s'affiche quand un document arrive, et l'agent reçoit aussi un e-mail.

## 3.3.0 — 2026-10-02 — Trois langues et mode sombre

- L'application existe en français, en arabe et en anglais. Le choix se fait en bas à droite.
- Un mode sombre est disponible, avec une petite bascule soleil / lune en bas à droite.

## 3.0.0 — 2026-10-02 — Sijil : nouveau nom et nouveau logo

- L'application s'appelle Sijil, avec un nouveau logo et de nouvelles couleurs.

## 1.8.0 — 2026-10-01 — Compte client (consultation)

- Nouveau rôle « Client » : il suit le pointage, le contrat, les attachements et les factures validés, sans rien modifier.

## 1.7.0 — 2026-10-01 — Historique des attachements et factures

- La liste des attachements et des factures validés, avec leurs PDF à télécharger.
- Un tableau par fonction montre ce qui a déjà été facturé et ce qui reste à facturer.

## 1.3.0 — 2026-10-01 — Prévisions

- Dès le premier pointage, l'application prévoit les jours de travail et de repos suivants. Un pointage réel n'est jamais remplacé.

## 1.2.0 — 2026-10-01 — Contrats

- L'attachement validé est figé, puis la facture est établie.

## 1.0.0 — 2026-10-01 — Première version

- Espaces agent, responsable d’équipe et administrateur. Pointage T / R / ABS. Demandes des agents regroupées par thème et envoyées à la direction.
