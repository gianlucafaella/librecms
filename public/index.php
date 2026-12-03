<?php
declare(strict_types=1);

// Front controller. L'app privata sta preferibilmente FUORI dalla document root (../app);
// se l'hosting obbliga a tenere tutto in public_html si usa ./app, protetta da regole server verificate dall'installer.
defined('PUBLIC_PATH') || define('PUBLIC_PATH', __DIR__); // il router di sviluppo può indicare un'altra cartella pubblica
$appPath = is_file(__DIR__ . '/paths.php') ? (require __DIR__ . '/paths.php')['app']
    : (is_file(__DIR__ . '/../app/bootstrap.php') ? __DIR__ . '/../app' : __DIR__ . '/app');

require $appPath . '/bootstrap.php';
(new GF\Core\App())->run();
