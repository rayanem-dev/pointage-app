<?php
// Copiez ce fichier en config.php et renseignez vos valeurs (config.php ne doit jamais être publié).
return [
    'db' => ['host' => 'localhost', 'name' => 'sijil', 'user' => 'sijil', 'pass' => 'mot-de-passe'],
    'timezone' => 'Africa/Algiers',
    'app_url' => 'https://votre-domaine.dz/sijil/',   // adresse publique de l'application (liens des e-mails)
    'mail_from' => 'noreply@votre-domaine.dz',         // expéditeur des e-mails (doit appartenir à votre domaine)
    // Envoi des e-mails (mot de passe oublié, accès des nouveaux clients, demandes d'essai…).
    // Sans la clé 'smtp', Sijil utilise la fonction mail() du serveur : simple, mais les messages peuvent être perdus ou classés en indésirables.
    // Recommandé : créez une boîte e-mail dans votre hébergement (ex. noreply@votre-domaine.dz) et renseignez-la ici (retirez les // du début).
    // 'smtp' => ['host' => 'mail.votre-domaine.dz', 'port' => 465, 'secure' => 'ssl', 'user' => 'noreply@votre-domaine.dz', 'pass' => 'mot-de-passe-de-la-boite'],
    //   secure : 'ssl' avec le port 465, ou 'tls' avec le port 587 ; 'mail_from' ci-dessus doit être cette même adresse.
    'data_dir' => __DIR__ . '/data',                   // documents et sauvegardes : de préférence HORS du dossier public
    'ocr' => true,                                     // lecture du contenu des documents (nécessite pdftotext / tesseract sur le serveur)
    'editeur' => ['nom' => 'JawlaDev', 'email' => '', 'tel' => ''],   // email : reçoit les demandes d'essai ; réponse (Reply-To) des messages envoyés aux clients
    // API d'administration JawlaDev (lecture seule) : de préférence la variable d'environnement JAWLA_ADMIN_KEY de l'hébergement ; à défaut, la clé ici (32 caractères au moins : openssl rand -base64 48). Sans clé, la route répond 503.
    // 'jawla_admin_key' => '',
    // Clé de chiffrement des sauvegardes (32 caractères aléatoires au moins, jamais dans un dépôt). Facultatif : sans elle, Sijil en génère une dans data/sauvegardes/.cle ; sans cette clé, les sauvegardes ne se relisent pas : la conserver avec elles.
    // 'backup_key' => '',
    // 'solo_actif' => false,   // Sijil Solo (espace gratuit d'une personne seule, confirmé par lien e-mail) : à passer à true quand l'espace solo est livré
    'debug' => false,                                  // true : affiche le détail des erreurs internes
    'cron_key' => 'changez-moi',                       // clé pour lancer cron.php depuis une URL (si votre hébergeur ne permet que cela)
];
