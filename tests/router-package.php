<?php
// Solo test: emula con il server integrato di PHP le regole di public/.htaccess per un pacchetto estratto
// (cartelle e file riservati → 403, file esistenti serviti, il resto al front controller).
// Non sostituisce una verifica su Apache/LiteSpeed reali.
$root = $_SERVER['DOCUMENT_ROOT'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('#^/(app|vendor|storage|tests|bin|dist)(/|$)#', $path)
    || preg_match('#(^|/)\.(?!well-known/)#', $path)
    || preg_match('#\.(md|lock|key|sql|log|dist|bak|ini|sh|zip|json)$#i', $path)
    || (str_starts_with($path, '/media/') && preg_match('/\.(php|phtml|phar)$/i', $path))
    || (preg_match('/\.(php\d?|phtml|phar)$/i', $path) && !in_array($path, ['/index.php', '/setup.php'], true))) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if ($path !== '/' && is_file($root . $path)) {
    return false;
}
if (!is_file($root . '/index.php')) {
    http_response_code(404);
    return true;
}
require $root . '/index.php';
