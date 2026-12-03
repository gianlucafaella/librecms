<?php
declare(strict_types=1);

/**
 * Build di rilascio (solo sul PC di sviluppo). Produce in dist/[<sito>-]release-<versione>/ (profili pubblici: dist/<package>-<versione>/):
 *   <pacchetto>.zip                              installazione completa (Modalità A: estrazione dal pannello)
 *   setup.php                                    estrazione guidata (Modalità B), legata a questo ZIP
 *   <pacchetto>-update-<versione>.zip            aggiornamento firmato per /admin → Sistema
 *   CREDENZIALE-INSTALLAZIONE.txt                token monouso (da NON caricare sul server)
 *   INSTALLAZIONE.md, AGGIORNAMENTO.md, report-test.txt, SHA256SUMS.txt
 *   docs/                                        altri documenti del sito (sites/<id>/docs/*.md), se presenti
 *
 * Uso: php bin/build.php [--site=gianlucafaella] [--skip-tests] [--version=X.Y.Z] [--out=cartella]
 *   --site sceglie il profilo in sites/<id>/ (file del sito fusi nel core, chiave di firma del sito)
 *   --version imposta la versione nel pacchetto (altrimenti GF_VERSION di app/bootstrap.php)
 *   Database di test: variabile GF_TEST_DB="host:porta:db:utente:password" (default: ambiente locale tools/)
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/lib-release.php';

$root = str_replace('\\', '/', dirname(__DIR__));
$opts = getopt('', ['site:', 'skip-tests', 'version:', 'out:']);
$php = PHP_BINARY;

function step(string $msg): void
{
    echo "\n▸ $msg\n";
}

function fail(string $msg): never
{
    fwrite(STDERR, "\nBUILD FALLITA: $msg\n");
    exit(1);
}

foreach (['zip', 'sodium'] as $ext) {
    extension_loaded($ext) || fail("estensione PHP $ext mancante");
}
try {
    $site = load_site($root, $opts['site'] ?? 'gianlucafaella');
} catch (RuntimeException $e) {
    fail($e->getMessage());
}
$secret = load_signing_key($site['package']);
$publicKey = base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret));

preg_match("/const GF_VERSION = '([^']+)'/", (string) file_get_contents("$root/app/bootstrap.php"), $m) || fail('GF_VERSION non trovata');
$version = $opts['version'] ?? $m[1];
preg_match('/^\d+\.\d+\.\d+$/', $version) || fail('versione non valida');
$out = rtrim(str_replace('\\', '/', $opts['out'] ?? "$root/dist/" . (isset($site['editions']) ? "{$site['package']}-$version" : ($site['id'] === 'gianlucafaella' ? '' : $site['id'] . '-') . "release-$version")), '/');
if (is_dir($out)) {
    fail("$out esiste già: incrementa la versione o eliminala");
}

// 1. Dipendenze PHP: nessuna libreria esterna (nessun Composer necessario).
// 2. Asset frontend: editor Tiptap compilato con esbuild (se le dipendenze npm sono installate).
step('Asset frontend');
if (is_dir("$root/editor/node_modules")) {
    passthru('cd ' . escapeshellarg("$root/editor") . ' && npm run build', $code);
    $code === 0 || fail('compilazione editor non riuscita');
} else {
    echo "  editor/node_modules assente: uso public/assets/js/editor.js già compilato.\n";
}
is_file("$root/public/assets/js/editor.js") || fail('public/assets/js/editor.js mancante');

// 3. Test automatici.
@mkdir($out, 0700, true);
$report = "Build {$site['product']} $version — " . date('c') . "\nPHP " . PHP_VERSION . "\n\n";
if (!isset($opts['skip-tests'])) {
    step('Test automatici');
    $db = explode(':', getenv('GF_TEST_DB') ?: '127.0.0.1:3307:gf_cms_test:gf_dev:gf_dev_local');
    count($db) === 5 || fail('GF_TEST_DB deve essere host:porta:db:utente:password');
    $cmd = escapeshellarg($php) . ' ' . escapeshellarg("$root/tests/run.php") . ' ' . implode(' ', array_map('escapeshellarg', $db)) . ' 2>&1';
    exec($cmd, $lines, $code);
    $report .= "== tests/run.php ==\n" . implode("\n", $lines) . "\n";
    echo '  ' . end($lines) . "\n";
    $code === 0 || (file_put_contents("$out/report-test.txt", $report) && fail("test non superati, vedi $out/report-test.txt"));
    $report .= "\nTest end-to-end (richiedono server locale): tests/e2e-install.php, tests/e2e-admin.php, tests/e2e-api.php, tests/e2e-package.php\n";
} else {
    $report .= "Test saltati (--skip-tests).\n";
}
file_put_contents("$out/report-test.txt", $report);

// 4. Release pulita: solo i file del codice (niente test, strumenti, sorgenti editor, credenziali, contenuti).
step('Preparazione file');
$files = release_files($root, $site['id']);
$contents = [];
foreach ($files as $logical => $abs) {
    $data = (string) file_get_contents($abs);
    if ($logical === 'app/bootstrap.php') {
        $data = preg_replace("/const GF_VERSION = '[^']+'/", "const GF_VERSION = '$version'", $data, 1);
    }
    $contents[$logical] = $data;
}
$contents['app/site.php'] = (string) file_get_contents("$root/sites/{$site['id']}/site.php");
ksort($contents);
foreach (array_keys($contents) as $p) {
    preg_match('#(^|/)(config\.php|secret\.key|installed\.lock|\.env|.*\.WordPress\..*\.xml)$#', $p) && fail("file riservato nel pacchetto: $p");
}
$manifest = [
    'package' => $site['package'] . '-update',
    'version' => $version,
    'min_from' => '0.1.0',
    'php_min' => $site['php_min'],
    'extensions' => ['pdo_mysql', 'mbstring', 'sodium', 'fileinfo', 'gd', 'zip'],
    'created_at' => date('c'),
    'files' => array_map(fn ($d) => hash('sha256', $d), $contents),
];
$manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
echo '  ' . count($contents) . " file, versione $version\n";

// 5. Token di installazione univoco: nel pacchetto solo il verificatore.
// Profili pubblici (install_token = 'file', es. LibreCMS): nessun token nel pacchetto, lo genera il server al primo avvio.
$fileToken = ($site['install_token'] ?? '') === 'file';
$token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', 'Kq'), '=');
$verifier = $fileToken ? '' : hash('sha256', $token);

// 6-8. Artefatti.
step('ZIP di installazione');
$zipName = $site['package'] . '.zip';
$zip = new ZipArchive();
$zip->open("$out/$zipName", ZipArchive::CREATE | ZipArchive::EXCL) === true || fail('impossibile creare lo ZIP');
foreach ($contents as $logical => $data) {
    // Nello ZIP la radice corrisponde a public_html: public/x → x, app/x → app/x.
    $zip->addFromString(str_starts_with($logical, 'public/') ? substr($logical, 7) : $logical, $data);
}
$zip->addFromString('app/manifest.json', $manifestJson);
$fileToken || $zip->addFromString('app/config/install.verifier', "sha256:$verifier\n");
$zip->addFromString('app/config/release.pub', "$publicKey\n");
// Licenza del profilo (es. LibreCMS: MIT), nello ZIP e accanto al pacchetto; {VERSION} diventa la versione.
if (is_file("$root/sites/{$site['id']}/LICENSE")) {
    $license = str_replace('{VERSION}', $version, (string) file_get_contents("$root/sites/{$site['id']}/LICENSE"));
    $zip->addFromString('LICENSE', $license);
    file_put_contents("$out/LICENSE.txt", $license);
}
// Istruzioni per personalizzare il sito con Claude Code (solo ZIP completo: l'aggiornamento non lo sovrascrive).
if (is_file("$root/sites/{$site['id']}/CLAUDE.md")) {
    $zip->addFromString('CLAUDE.md', (string) file_get_contents("$root/sites/{$site['id']}/CLAUDE.md"));
}
$zip->close() || fail('scrittura ZIP non riuscita');

step('Pacchetto di aggiornamento firmato');
$update = "{$site['package']}-update-$version.zip";
$zip = new ZipArchive();
$zip->open("$out/$update", ZipArchive::CREATE | ZipArchive::EXCL) === true || fail('impossibile creare il pacchetto di aggiornamento');
$zip->addFromString('manifest.json', $manifestJson);
$zip->addFromString('manifest.sig', base64_encode(sodium_crypto_sign_detached($manifestJson, $secret)));
foreach ($contents as $logical => $data) {
    $zip->addFromString('files/' . $logical, $data);
}
$zip->close() || fail('scrittura pacchetto non riuscita');
sodium_memzero($secret);

step('setup.php e documentazione');
$setup = strtr((string) file_get_contents(__DIR__ . '/setup.template.php'), [
    '__ZIP_NAME__' => $zipName,
    '__ZIP_SHA256__' => hash_file('sha256', "$out/$zipName"),
    '__TOKEN_VERIFIER__' => $verifier,
    '__VERSION__' => $version,
    '__PRODUCT__' => $site['product'],
    '__PHP_MIN__' => $site['php_min'],
]);
file_put_contents("$out/setup.php", $setup);
foreach (['INSTALLAZIONE.md', 'AGGIORNAMENTO.md'] as $doc) {
    $src = is_file("$root/sites/{$site['id']}/docs/$doc") ? "$root/sites/{$site['id']}/docs/$doc" : "$root/$doc";
    is_file($src) ? copy($src, "$out/$doc") : fail("$doc mancante");
}
// Documentazione del sito (manuali, report): copiata in docs/ accanto al pacchetto. LibreCMS include anche l'API (Claude Code).
if (isset($site['editions'])) {
    is_dir("$out/docs") || mkdir("$out/docs", 0755);
    copy("$root/docs/API.md", "$out/docs/API.md");
}
foreach (glob("$root/sites/{$site['id']}/docs/*.md") ?: [] as $doc) {
    if (!in_array(basename($doc), ['INSTALLAZIONE.md', 'AGGIORNAMENTO.md'], true)) {
        is_dir("$out/docs") || mkdir("$out/docs", 0755);
        copy($doc, "$out/docs/" . basename($doc));
    }
}
if (!$fileToken) {
    file_put_contents("$out/CREDENZIALE-INSTALLAZIONE.txt", "{$site['product']} $version — token di installazione monouso\n\n$token\n\n"
        . "Serve in /install (e in setup.php). Conservalo separato dallo ZIP, non caricarlo sul server.\nDopo l'installazione non è più valido.\n");
    @chmod("$out/CREDENZIALE-INSTALLAZIONE.txt", 0600);
}
$sums = '';
foreach ([$zipName, $update, 'setup.php'] as $f) {
    $sums .= hash_file('sha256', "$out/$f") . "  $f\n";
}
file_put_contents("$out/SHA256SUMS.txt", $sums);

echo "\nPronto in $out\n";
foreach (scandir($out) as $f) {
    if ($f[0] !== '.') {
        printf("  %-45s %8s KB\n", $f, number_format(filesize("$out/$f") / 1024, 0, ',', '.'));
    }
}
echo $fileToken ? "\nNessun token nel pacchetto: lo genera il server al primo avvio (app/config/install-token.php, setup-token.php).\n"
    : "\nIl token è in CREDENZIALE-INSTALLAZIONE.txt: consegnalo separatamente.\n";
