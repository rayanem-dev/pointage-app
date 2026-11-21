<?php
// Tâche planifiée : à lancer toutes les 30 minutes.
//   cPanel / hébergeur : */30 * * * *  php /chemin/vers/sijil/cron.php
//   ou par adresse : https://votre-domaine/sijil/cron.php?key=<cron_key de config.php>
declare(strict_types=1);
require __DIR__ . '/src/bootstrap.php';
if (PHP_SAPI !== 'cli' && !hash_equals((string)conf('cron_key', ''), (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Accès refusé'); }
try {
    // chaque société active (l'espace principal sans annuaire, ou toutes les sociétés de l'annuaire) : pointage automatique et nettoyage des dépôts
    $faits = Tenants::pourChaque(function ($code) { $f = Auto::run(); Documents::purgerAnciens(); return $f; });
    Store::setPrefix(''); try { Demo::tick(); } catch (Throwable $e) { error_log('Démonstration (remise à zéro) : ' . $e->getMessage()); }
    Store::setPrefix(''); Cache::purge();
    echo json_encode(['ok' => true, 'pointage_auto' => count($faits) === 1 && isset($faits['']) ? $faits[''] : $faits]) . "\n";
} catch (Throwable $e) { error_log('cron : ' . $e->getMessage()); http_response_code(500); echo json_encode(['ok' => false, 'error' => $e->getMessage()]) . "\n"; }
