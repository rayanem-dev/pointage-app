# Ouvrir Sijil Solo — marche à suivre

Sijil Solo (espace gratuit d'une personne seule : rotation, calendrier, congés, événements personnels) est **fermé par défaut**. Rien ne change pour les entreprises tant qu'il est fermé.

## Avant d'ouvrir
1. **Messagerie réglée** (console de l'éditeur → Vitrine → Abonnés → carte « Messagerie ») et un e-mail d'essai reçu : les liens de confirmation et les codes en dépendent. Sans messagerie réglée, l'ouverture est refusée.
2. **Adresse publique** : `app_url` de `config.php` = `https://sijil.jawladev.com/` (ou vide : l'application corrige l'ancienne adresse).
3. **Tâche planifiée** : `cron.php` appelé au moins une fois par jour (comptes dormants, sauvegarde « SOLO » de secours).
4. **Sauvegardes** : clé de chiffrement conservée (`backup_key` dans `config.php`, sinon `data/sauvegardes/.cle` : à sauvegarder hors du serveur).
5. **Console JawlaDev** : doit accepter l'espace de sauvegarde `SOLO` (portée `solo`, pas un client) et le champ `solo` de `/clients` ; à vérifier avec la session JawlaDev avant l'annonce.

## Ouvrir
Console de l'éditeur → **Vitrine → Abonnés → carte « Sijil Solo »** : la carte liste les six contrôles préalables (✓ ok, ⚠ à surveiller, ✗ bloquant) puis **Ouvrir Sijil Solo** (confirmation). Variante : `'solo_actif' => true` dans `config.php` (la console ne pourra alors plus fermer : retirer la ligne du serveur).

Dès l'ouverture : l'écran de connexion propose le solo aux adresses qu'aucune entreprise ne connaît ; la démonstration est à l'adresse `https://sijil.jawladev.com/?solo=demo` (à envoyer après inscription sur la vitrine, jamais affichée sur la page publique).

## Connexion avec Google (facultative)
Sans elle, l'espace solo s'ouvre par un lien envoyé à l'adresse. Avec elle, un bouton « Continuer avec Google » apparaît pour les adresses qu'aucune entreprise ne connaît (le script de Google n'est chargé qu'à ce moment, jamais sur la connexion d'une entreprise).
1. Google Cloud Console → **APIs et services → Identifiants → Créer des identifiants → ID client OAuth → Application Web**. Origine JavaScript autorisée : `https://sijil.jawladev.com` (pas d'URI de redirection). Écran de consentement : type externe, portées par défaut (e-mail, profil), à publier.
2. Copier l'**ID client** (`123456789-abc.apps.googleusercontent.com`) dans la carte « Sijil Solo » de la console (champ « Connexion avec Google ») → Enregistrer. Vide = pas de bouton.
3. Le serveur vérifie le jeton (signature avec les certificats publics de Google, audience, expiration, adresse vérifiée, nonce à usage unique) : l'hébergement doit pouvoir joindre `https://www.googleapis.com/oauth2/v1/certs` (sinon message « Connexion Google momentanément indisponible » et le lien par e-mail reste proposé). Une adresse d'entreprise ne reçoit jamais de session solo, même avec Google.

## Fermer (retour arrière)
Même carte → **Fermer Sijil Solo**. Les sessions solo s'arrêtent, plus aucun lien n'est envoyé ; **les comptes et leurs données restent** ; rouvrir les rétablit. Rien n'est supprimé par la fermeture.

## Surveiller
- La carte affiche comptes / plafond (5 000 par défaut, `solo_max`) et comptes actifs sur 30 jours.
- Comptes dormants : un avertissement à 11 mois sans connexion, suppression 30 jours plus tard (`solo_dormant_jours`, 365 par défaut ; 50 e-mails au plus par jour).
- Sauvegarde « SOLO » : 7 jours conservés, chiffrée, restauration protégée (retaper `SOLO`).
- Règles : l'entreprise a toujours priorité ; jamais de fusion automatique ; aucun appel d'entreprise n'est ouvert à une session solo.

## Tests
`php tests/{emailespaces,solo_acces,solo_espace,solo_vie,solo_transfert,solo_demo,solo_ouverture}.php` (chacun vide la base de test : rejouer `parity.sh` ensuite) ; parcours téléphone : iPhone 13 et Pixel 7 simulés (lien → réglage → congé → calendrier), FR clair et AR sombre, sans erreur.
