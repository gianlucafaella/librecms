<?php
declare(strict_types=1);
// Svuota la cache HTML delle pagine pubbliche. Uso: php bin/cache-clear.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';
echo 'Pagine rimosse dalla cache: ' . GF\Core\Cache::flush() . "\n";
