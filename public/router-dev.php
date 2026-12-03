<?php
// Solo sviluppo: router per il server integrato di PHP (php -S). Non incluso nel pacchetto di produzione.
// Con GF_SITE la document root è sites/<id>/.dev/public (media del sito); gli asset vengono cercati
// prima in sites/<id>/public, poi in public/ del core.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $path;
if (str_starts_with($path, '/media/') && preg_match('/\.(php|phtml|phar)$/i', $path)) {
    http_response_code(403);
    return true;
}
$root = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');
// php -S non gestisce le richieste Range (Apache e LiteSpeed sì): senza, i browser non possono spostarsi in audio e video.
if (str_starts_with($path, '/media/') && isset($_SERVER['HTTP_RANGE']) && is_file($root . $path) && !str_contains($path, '..')
    && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $rg) && preg_match('/\.(mp3|m4a|ogg|mp4|webm)$/i', $path, $ext)) {
    $size = filesize($root . $path);
    $start = $rg[1] === '' ? max(0, $size - (int) $rg[2]) : (int) $rg[1];
    $end = $rg[1] !== '' && $rg[2] !== '' ? min((int) $rg[2], $size - 1) : $size - 1;
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        return true;
    }
    $types = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg', 'mp4' => 'video/mp4', 'webm' => 'video/webm'];
    http_response_code(206);
    header('Content-Type: ' . $types[strtolower($ext[1])]);
    header('Accept-Ranges: bytes');
    header("Content-Range: bytes $start-$end/$size");
    header('Content-Length: ' . ($end - $start + 1));
    $fh = fopen($root . $path, 'rb');
    fseek($fh, $start);
    echo fread($fh, $end - $start + 1);
    fclose($fh);
    return true;
}
if ($root !== str_replace('\\', '/', __DIR__)) {
    if ($path !== '/' && is_file($root . $path) && !str_ends_with($path, '.php') && !str_contains($path, '/.')) {
        return false;
    }
    $site = getenv('GF_SITE') ?: '';
    foreach ([dirname(__DIR__) . "/sites/$site/public", __DIR__] as $dir) {
        if ($site !== '' && $path !== '/' && is_file($dir . $path) && !str_ends_with($path, '.php') && !str_contains($path, '/.')) {
            $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
                'webp' => 'image/webp', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2', 'json' => 'application/json'];
            header('Content-Type: ' . ($types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
            readfile($dir . $path);
            return true;
        }
    }
    define('PUBLIC_PATH', $root);
} elseif ($path !== '/' && is_file($file) && !str_ends_with($file, '.php') && !str_contains($path, '/.')) {
    return false;
}
require __DIR__ . '/index.php';
