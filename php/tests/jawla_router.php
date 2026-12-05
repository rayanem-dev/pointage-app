<?php
// Routeur du serveur PHP intégré (essai à la main, à la place de la réécriture Apache) : php -S 127.0.0.1:8097 -t php/public php/tests/jawla_router.php
if (preg_match('#^/jawla-admin/v1/(clients|ping|evaluation|licence)/?$#', (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) { require __DIR__ . '/../public/jawla-admin.php'; return true; }
return false;
