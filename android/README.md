# Sijil pour Android (TWA)

Enveloppe Android de l'application web https://sijil.jawladev.com/ (Trusted Web Activity, outil Bubblewrap). Aucune réécriture : l'application s'ouvre en plein écran et reste mise à jour côté serveur. **Sijil Solo est dans la même application** : un seul paquet couvre les deux.

- Identifiant du paquet : `com.jawladev.sijil` — nom : « Sijil ».
- `twa-manifest.json` : réglages Bubblewrap (jamais de clé ni de mot de passe dedans).
- Construction : workflow manuel `.github/workflows/android.yml` (Actions → « Construire Sijil Android »). Il lit les secrets du propriétaire ; sans secrets, il signe avec une clé de TEST jetable créée pendant l'exécution (le résultat ne peut pas être publié).

## Ce que doit faire le propriétaire (rien de tout cela n'est dans le dépôt)
1. Créer le compte développeur Google Play (frais uniques).
2. Créer sa clé de signature : `keytool -genkeypair -v -keystore sijil-android.keystore -alias sijil -keyalg RSA -keysize 2048 -validity 10000` (ou laisser *Play App Signing* gérer la clé de signature finale : dans ce cas la clé ci-dessus n'est que la clé d'*upload*). La garder chez soi ; ne jamais la committer ni la coller dans une conversation.
3. Ajouter les secrets du dépôt : `ANDROID_KEYSTORE_BASE64` (`base64 -w0 sijil-android.keystore`), `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_PASSWORD`, `ANDROID_KEY_ALIAS` (sijil).
4. Donner l'empreinte SHA-256 **publique** du certificat de signature (`keytool -list -v -keystore sijil-android.keystore -alias sijil`, ou Play Console → Intégrité de l'application → Signature) : elle se colle dans `php/public/.well-known/assetlinks.json` (valeur de `sha256_cert_fingerprints`). Tant qu'elle n'y est pas, l'application affiche une barre d'adresse (mode de repli « customtabs »).
5. Remplir la fiche Play (textes FR / EN / AR, captures, politique de confidentialité : https://sijil.jawladev.com/ ) et publier lui-même. **Rien n'est publié sans son accord.**

## Différences avec la PWA
- Notifications push : désactivées (la PWA n'en envoie pas).
- Photos et documents : les champs fichier fonctionnent (sélecteur Android ou appareil photo).
- Hors ligne : coquille de l'application seulement, les données exigent le réseau, comme la PWA.
- PDF / Excel / Word : téléchargements gérés par Chrome (dossier Téléchargements). Impression : `window.print` de Chrome (« Enregistrer en PDF »).
- Le bouton « Installer » de la brique `boutoninstaller` ne s'affiche pas quand l'application est déjà lancée en plein écran.

## Vérifier la liaison (assetlinks)
`curl -s https://sijil.jawladev.com/.well-known/assetlinks.json` doit répondre en JSON, sans redirection, avec le nom du paquet et l'empreinte. Test Google : https://digitalassetlinks.googleapis.com/v1/statements:list?source.web.site=https://sijil.jawladev.com&relation=delegate_permission/common.handle_all_urls
