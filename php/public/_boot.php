<?php
// Charge Sijil : dossier « src » à côté de « public » (cas normal), ou ailleurs si public/base.txt contient son chemin, absolu ou relatif à ce dossier (hébergement mutualisé).
$base = is_file(__DIR__ . '/base.txt') ? rtrim(trim((string)file_get_contents(__DIR__ . '/base.txt')), '/') : __DIR__ . '/..';
if ($base !== '' && $base[0] !== '/' && !preg_match('~^[A-Za-z]:~', $base)) $base = __DIR__ . '/' . $base; // chemin relatif (ex. « app ») : par rapport à ce dossier, quand le compte FTP ne voit que le dossier du site
require $base . '/src/bootstrap.php';
