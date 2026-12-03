<?php
declare(strict_types=1);

const GF_VERSION = '0.3.0';
define('APP_PATH', __DIR__);

// Profilo del sito: nel pacchetto è app/site.php (con i file del sito già fusi nel core);
// nel repository di sviluppo si sceglie con GF_SITE e i file in sites/<id>/ hanno la precedenza.
// In sviluppo ogni sito diverso da gianlucafaella tiene configurazione e dati in sites/<id>/.dev/.
if (is_file(__DIR__ . '/site.php')) {
    define('SITE', require __DIR__ . '/site.php');
    define('SITE_OVERLAY', null);
    $dataPath = __DIR__;
} else {
    $siteId = getenv('GF_SITE') ?: 'gianlucafaella';
    preg_match('/^[a-z0-9-]+$/', $siteId) || exit("GF_SITE non valido\n");
    define('SITE', require dirname(__DIR__) . '/sites/' . $siteId . '/site.php');
    define('SITE_OVERLAY', dirname(__DIR__) . '/sites/' . $siteId);
    $dataPath = $siteId === 'gianlucafaella' ? __DIR__ : SITE_OVERLAY . '/.dev';
    unset($siteId);
}
define('CONFIG_PATH', $dataPath . '/config');
define('STORAGE_PATH', $dataPath . '/storage');
unset($dataPath);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'GF\\')) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 3)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/src/helpers.php';

foreach (['cache', 'logs', 'ratelimit', 'sessions', 'tmp'] as $dir) {
    if (!is_dir(STORAGE_PATH . '/' . $dir)) {
        @mkdir(STORAGE_PATH . '/' . $dir, 0750, true);
    }
}

// Errori mai mostrati ai visitatori (indipendentemente da php.ini dell'hosting): solo nel log privato.
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');

set_exception_handler(static function (Throwable $e): void {
    @error_log(date('c') . ' ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n", 3, STORAGE_PATH . '/logs/error.log');
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $debug = GF\Core\Config::get('app.debug', false);
    echo '<!doctype html><meta charset="utf-8"><title>Errore</title><h1>Si è verificato un errore</h1>';
    if ($debug) {
        echo '<pre>' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
    }
});
