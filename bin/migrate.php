<?php
declare(strict_types=1);
// Applica le migrazioni in sospeso (dopo un aggiornamento del codice). Uso: php bin/migrate.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Cache;
use GF\Core\Config;
use GF\Core\Database;
use GF\Core\Migrator;

if (!Config::loadFile(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "CMS non installato.\n");
    exit(1);
}
$done = (new Migrator(Database::pdo()))->migrate();
echo $done ? 'Applicate: ' . implode(', ', $done) . "\n" : "Nessuna migrazione in sospeso.\n";
Cache::flush();
