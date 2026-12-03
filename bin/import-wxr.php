<?php
declare(strict_types=1);

/**
 * Importa un export WordPress nel CMS (ambiente locale di prova).
 * Uso: [GF_SITE=<id>] php bin/import-wxr.php <file.xml> [cartella wp-content/uploads locale] [--dry-run]
 * --dry-run: esegue tutto in una transazione annullata alla fine (nessuna modifica al DB né ai file) e scrive solo il report.
 * Scrive il report in dist/[<id>-]report-importazione.md
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$importSite = getenv('GF_SITE') ?: 'gianlucafaella';
$devPublic = dirname(__DIR__) . "/sites/$importSite/.dev/public";
define('PUBLIC_PATH', $importSite !== 'gianlucafaella' && is_dir($devPublic) ? $devPublic : dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Config;
use GF\Core\Database as DB;
use GF\Import\WxrImporter;

if (!Config::loadFile(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "CMS non installato: esegui prima l'installer.\n");
    exit(1);
}
DB::set(DB::connect(Config::get('db')));
$args = array_values(array_filter(array_slice($argv, 1), fn ($a) => $a !== '--dry-run'));
$dry = in_array('--dry-run', $argv, true);
$file = $args[0] ?? '';
if (!is_file($file)) {
    fwrite(STDERR, "Uso: php bin/import-wxr.php <file.xml> [uploads-dir] [--dry-run]\n");
    exit(1);
}
$report = (new WxrImporter(PUBLIC_PATH . '/media', $args[1] ?? null, $dry))->import($file);
$md = WxrImporter::formatReport($report) . ($dry ? "\n_Prova (--dry-run): nessuna modifica salvata._\n" : '');
@mkdir(dirname(__DIR__) . '/dist', 0755, true);
file_put_contents(dirname(__DIR__) . '/dist/' . ($importSite !== 'gianlucafaella' ? "$importSite-" : '') . 'report-importazione.md', $md);
echo $md;
