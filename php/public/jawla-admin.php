<?php
// Point d'entrée de l'API d'administration JawlaDev (lecture seule) : /jawla-admin/v1/clients et /jawla-admin/v1/ping (réécriture dans .htaccess). Voir src/JawlaAdmin.php.
declare(strict_types=1);
header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Type: application/json; charset=utf-8');
try {
    require __DIR__ . '/_boot.php';
    $cle = JawlaAdmin::cle();
    $chemin = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    [$code, $corps] = JawlaAdmin::repondre((string)($_SERVER['REQUEST_METHOD'] ?? ''), $chemin, $_SERVER, (string)file_get_contents('php://input'), $cle);
} catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); $code = 503; $corps = null; }
http_response_code($code);
if ($corps !== null) echo $corps;
