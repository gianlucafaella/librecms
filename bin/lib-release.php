<?php
declare(strict_types=1);

// Funzioni condivise dagli script di build (solo sviluppo, non incluse nel pacchetto).

/** Profilo del sito (sites/<id>/site.php): nome pacchetto, requisiti e chiave di firma propri. */
function load_site(string $root, string $id): array
{
    if (!preg_match('/^[a-z0-9-]+$/', $id) || !is_file("$root/sites/$id/site.php")) {
        throw new RuntimeException("Profilo sito mancante: sites/$id/site.php");
    }
    return require "$root/sites/$id/site.php";
}

/** Chiave di firma del sito: %USERPROFILE%/.<package>/release-signing.key (o GF_SIGNING_KEY). */
function signing_key_path(string $package = 'gianlucafaella-cms'): string
{
    if ($env = getenv('GF_SIGNING_KEY')) {
        return $env;
    }
    $home = getenv('USERPROFILE') ?: getenv('HOME') ?: sys_get_temp_dir();
    return rtrim(str_replace('\\', '/', $home), '/') . "/.$package/release-signing.key";
}

function load_signing_key(string $package = 'gianlucafaella-cms'): string
{
    $file = signing_key_path($package);
    $raw = base64_decode(trim((string) @file_get_contents($file)), true);
    if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
        fwrite(STDERR, "Chiave di firma non trovata o non valida in $file.\nCreala con: php bin/keygen.php --site=<id>\n");
        exit(1);
    }
    return $raw;
}

/**
 * Elenco dei file del codice da distribuire (percorsi logici public/... e app/...).
 * Con $site, i file in sites/<id>/app e sites/<id>/public sostituiscono o si aggiungono a quelli del core.
 */
function release_files(string $root, ?string $site = null): array
{
    $files = [];
    $add = function (string $logical, string $abs) use (&$files) {
        $files[$logical] = $abs;
    };
    foreach (['public/index.php', 'public/.htaccess', 'public/media/.htaccess', 'app/.htaccess', 'app/bootstrap.php'] as $f) {
        if (!is_file("$root/$f")) {
            throw new RuntimeException("File mancante: $f");
        }
        $add($f, "$root/$f");
    }
    foreach (['public/assets', 'app/src', 'app/views', 'app/migrations'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile()) {
                $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
                $add($rel, $f->getPathname());
            }
        }
    }
    if ($site !== null) {
        foreach (['app', 'public'] as $dir) {
            $base = "$root/sites/$site/$dir";
            if (!is_dir($base)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $add($dir . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1)), $f->getPathname());
                }
            }
        }
    }
    ksort($files);
    return $files;
}
