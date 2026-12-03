<?php
declare(strict_types=1);

/**
 * Test end-to-end di distribuzione: build → setup.php (Modalità B) → installer → aggiornamenti firmati
 * (rifiuti, manutenzione, ripristino versione, completamento) → backup e ripristino.
 * Usa una chiave di firma temporanea, una cartella temporanea come public_html e un server PHP sulla porta 8091.
 * ATTENZIONE: svuota il database di test indicato.
 * Uso: [GF_SITE=<id>] php tests/e2e-package.php <db-host> <db-port> <db-name> <db-user> <db-pass>
 *   GF_SITE sceglie il profilo in sites/<id>/ da costruire e installare (default gianlucafaella).
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
[$_, $dbHost, $dbPort, $dbName, $dbUser, $dbPass] = $argv + ['', '127.0.0.1', '3307', 'gf_cms_test', 'gf_dev', 'gf_dev_local'];
$root = str_replace('\\', '/', dirname(__DIR__));
$siteId = getenv('GF_SITE') ?: 'gianlucafaella';
$siteCfg = require "$root/sites/$siteId/site.php";
$pkg = $siteCfg['package'];
// Profili pubblici (LibreCMS): nessun token nel pacchetto, lo genera il server (setup-token.php, app/config/install-token.php).
$fileToken = ($siteCfg['install_token'] ?? '') === 'file';
$php = PHP_BINARY;
$work = str_replace('\\', '/', sys_get_temp_dir()) . '/gf-pkg-' . bin2hex(random_bytes(4));
$site = "$work/public_html";
$base = 'http://127.0.0.1:8091';
$jar = "$work/cookies.txt";
$fails = 0;
mkdir($site, 0777, true);

function check(string $label, bool $ok, mixed $extra = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : ' — ' . (is_string($extra) ? $extra : json_encode($extra))) . "\n";
    $fails += $ok ? 0 : 1;
}

function req(string $method, string $path, array $post = [], bool $multipart = false): array
{
    global $base, $jar;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 120]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$info['http_code'], $body, (string) parse_url($info['redirect_url'] ?? '', PHP_URL_PATH)];
}

function csrf(string $html): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

function flash(string $html): string
{
    return preg_match('/<div class="alert (?:ok|error)" role="(?:status|alert)">(.*?)<\/div>/s', $html, $m) ? trim(strip_tags($m[1])) : '';
}

function build(string $version, string $out): void
{
    global $php, $root, $siteId;
    exec(escapeshellarg($php) . ' ' . escapeshellarg("$root/bin/build.php") . " --site=$siteId --skip-tests --version=$version --out=" . escapeshellarg($out) . ' 2>&1', $o, $code);
    if ($code !== 0) {
        echo implode("\n", $o), "\n";
        exit("Build $version fallita\n");
    }
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

function resetDb(PDO $pdo): void
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec("DROP TABLE `$t`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

function versionOnDisk(): string
{
    global $site;
    preg_match("/const GF_VERSION = '([^']+)'/", (string) file_get_contents("$site/app/bootstrap.php"), $m);
    return $m[1] ?? '?';
}

$pdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
resetDb($pdo);

// Chiave di firma temporanea (mai quella reale).
$keyFile = "$work/test-signing.key";
file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
putenv("GF_SIGNING_KEY=$keyFile");

$server = null;
try {
    echo "Build\n";
    build('0.1.0', "$work/r010");
    build('0.1.1', "$work/r011");
    build('0.1.2', "$work/r012");
    $z = new ZipArchive();
    $z->open("$work/r010/{$pkg}.zip");
    $names = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $names[] = $z->getNameIndex($i);
    }
    $z->close();
    check('ZIP: front controller, app, asset compilati e verificatore', in_array('index.php', $names, true) && in_array('app/bootstrap.php', $names, true) && in_array('assets/js/editor.js', $names, true) && in_array('app/config/install.verifier', $names, true) !== $fileToken);
    $leak = array_filter($names, fn ($n) => preg_match('#(^|/)(tests|tools|bin|editor|dist|docs)/|config\.php$|secret\.key$|router-dev|memory\.md|indicazioni|media/uploads/|\.xml$#', $n));
    check('ZIP: niente test, strumenti, sorgenti, credenziali o contenuti', !$leak, array_values($leak));
    if ($fileToken) {
        check('nessun token né credenziale nel pacchetto pubblico', !is_file("$work/r010/CREDENZIALE-INSTALLAZIONE.txt") && str_contains((string) file_get_contents("$work/r010/setup.php"), "TOKEN_VERIFIER = ''"));
    } else {
        $token = trim(explode("\n", (string) file_get_contents("$work/r010/CREDENZIALE-INSTALLAZIONE.txt"))[2]);
        check('token consegnato separatamente, non nello ZIP', strlen($token) >= 30 && !str_contains((string) file_get_contents("$work/r010/{$pkg}.zip"), $token));
    }
    check('documentazione e report prodotti', is_file("$work/r010/INSTALLAZIONE.md") && is_file("$work/r010/AGGIORNAMENTO.md") && is_file("$work/r010/report-test.txt"));

    copy("$work/r010/{$pkg}.zip", "$site/{$pkg}.zip");
    copy("$work/r010/setup.php", "$site/setup.php");
    $server = proc_open([$php, '-d', 'upload_max_filesize=40M', '-d', 'post_max_size=80M', '-S', '127.0.0.1:8091', '-t', $site, "$root/tests/router-package.php"], [['pipe', 'r'], ['file', "$work/server.log", 'a'], ['file', "$work/server.log", 'a']], $pipes);
    usleep(700000);

    echo "setup.php (Modalità B)\n";
    [$c, $h] = req('GET', '/setup.php');
    check('form del token', $c === 200 && str_contains($h, $fileToken ? 'setup-token.php' : 'Token di installazione'));
    if ($fileToken) {
        preg_match('/\b([2-9A-HJ-NP-Z]{4}(?:-[2-9A-HJ-NP-Z]{4}){3})\b/', (string) @file_get_contents("$site/setup-token.php"), $m);
        $token = $m[1] ?? '';
        check('setup-token.php generato sul server e non leggibile dal web', $token !== '' && str_contains($h, 'setup-token.php') && !str_contains(req('GET', '/setup-token.php')[1], $token));
    }
    [$c] = req('GET', "/{$pkg}.zip");
    check('ZIP non scaricabile via web', $c === 403, (string) $c);
    [$c, $h] = req('POST', '/setup.php', ['token' => 'sbagliato']);
    check('token errato → 403', $c === 403 && str_contains($h, 'non valido'));
    file_put_contents("$site/{$pkg}.zip", 'X', FILE_APPEND);
    [$c, $h] = req('POST', '/setup.php', ['token' => $token]);
    check('archivio alterato → rifiutato senza estrarre', $c === 422 && !is_dir("$site/app"));
    copy("$work/r010/{$pkg}.zip", "$site/{$pkg}.zip");
    [$c, , $loc] = req('POST', '/setup.php', ['token' => $token]);
    check('estrazione → redirect al wizard', $c === 303 && $loc === 'install/' || $loc === '/install/', "$c $loc");
    check('file estratti, ZIP e setup.php eliminati', is_file("$site/app/bootstrap.php") && is_file("$site/.htaccess") && !is_file("$site/{$pkg}.zip") && !is_file("$site/setup.php") && !is_file("$site/setup-token.php"));

    echo "Installer\n";
    if ($fileToken) {
        req('GET', '/install/');
        preg_match('/\b([2-9A-HJ-NP-Z]{4}(?:-[2-9A-HJ-NP-Z]{4}){3})\b/', (string) @file_get_contents("$site/app/config/install-token.php"), $m);
        $token = $m[1] ?? '';
        check('token dell\'installer generato in app/config e non scaricabile', $token !== '' && !str_contains(req('GET', '/app/config/install-token.php')[1], $token));
    }
    exec(escapeshellarg($php) . ' ' . escapeshellarg("$root/tests/e2e-install.php") . " $base " . escapeshellarg($token) . " $dbHost $dbPort $dbName $dbUser $dbPass " . escapeshellarg("$work/admin.json") . ' 2>&1', $o, $code);
    check('wizard completo sul pacchetto estratto (' . trim((string) end($o)) . ')', $code === 0, implode("\n", array_filter($o, fn ($l) => str_contains($l, 'FAIL'))));
    $admin = json_decode((string) file_get_contents("$work/admin.json"), true);
    foreach (['/app/config/config.php', '/app/config/secret.key', '/app/manifest.json', '/app/storage/logs/error.log', '/.htaccess'] as $p) {
        check("$p non scaricabile (regole del pacchetto)", req('GET', $p)[0] === 403);
    }

    echo "Aggiornamenti firmati\n";
    [, $h] = req('GET', '/admin/login');
    req('POST', '/admin/login', ['_csrf' => csrf($h), 'email' => $admin['email'], 'password' => $admin['password']]);
    [, $h] = req('GET', '/admin/login/2fa');
    [$c, , $loc] = req('POST', '/admin/login/2fa', ['_csrf' => csrf($h), 'code' => $admin['codes'][0]]);
    check('accesso admin con codice di recupero', $loc === '/admin', "$c $loc");
    [$c, $h] = req('GET', '/admin/sistema');
    check('pagina Sistema: versione 0.1.0 e file integri', $c === 200 && str_contains($h, '<strong>0.1.0</strong>') && str_contains($h, 'Tutti i file del codice corrispondono'));
    $t = csrf($h);

    // Contenuto creato prima degli aggiornamenti: deve sopravvivere.
    [, $h] = req('GET', '/admin/contenuti/post/nuovo');
    req('POST', '/admin/contenuti/post/nuovo', ['_csrf' => csrf($h), 'title' => 'Sopravvivo agli aggiornamenti', 'slug' => 'sopravvivo', 'status' => 'published', 'published_at' => date('Y-m-d\TH:i', time() - 3600), 'body' => '<p>ok</p>']);

    $upload = function (string $file) use (&$t) {
        [$c, $h, $loc] = req('POST', '/admin/sistema/aggiorna', ['_csrf' => $t, 'package' => new CURLFile($file, 'application/zip', basename($file))], true);
        return [$c, $loc];
    };
    $show = function () use (&$t): string {
        [, $h] = req('GET', '/admin/sistema');
        $t = csrf($h) ?: $t;
        return flash($h);
    };

    // Pacchetto alterato: un file cambiato senza nuova firma.
    copy("$work/r011/{$pkg}-update-0.1.1.zip", "$work/tampered.zip");
    $z = new ZipArchive();
    $z->open("$work/tampered.zip");
    $z->addFromString('files/app/views/admin/message.php', '<?php echo "pwned";');
    $z->close();
    $upload("$work/tampered.zip");
    check('file alterato nel pacchetto → rifiutato', str_contains($show(), 'alterato') && versionOnDisk() === '0.1.0');

    // Pacchetto firmato con un'altra chiave.
    $z = new ZipArchive();
    $z->open("$work/r011/{$pkg}-update-0.1.1.zip");
    $mj = $z->getFromName('manifest.json');
    $z->close();
    copy("$work/r011/{$pkg}-update-0.1.1.zip", "$work/foreign.zip");
    $z->open("$work/foreign.zip");
    $z->addFromString('manifest.sig', base64_encode(sodium_crypto_sign_detached($mj, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()))));
    $z->close();
    $upload("$work/foreign.zip");
    check('firma di un’altra chiave → rifiutato', str_contains($show(), 'Firma non valida'));

    // Percorso fuori dalle cartelle gestite, anche se firmato correttamente.
    $m = json_decode($mj, true);
    $m['files']['app/config/config.php'] = hash('sha256', '<?php return [];');
    $mj2 = json_encode($m);
    copy("$work/r011/{$pkg}-update-0.1.1.zip", "$work/evil.zip");
    $z->open("$work/evil.zip");
    $z->addFromString('manifest.json', $mj2);
    $z->addFromString('manifest.sig', base64_encode(sodium_crypto_sign_detached($mj2, base64_decode((string) file_get_contents($keyFile)))));
    $z->addFromString('files/app/config/config.php', '<?php return [];');
    $z->close();
    $upload("$work/evil.zip");
    check('firmato ma con percorso non ammesso (config) → rifiutato', str_contains($show(), 'Percorso non ammesso'));

    // Aggiornamento 0.1.1 senza seguire il redirect: sito in manutenzione, poi ripristino versione.
    [$c, $loc] = $upload("$work/r011/{$pkg}-update-0.1.1.zip");
    check('0.1.1 applicato, completamento in nuova richiesta', $c === 303 && $loc === '/admin/sistema/completa' && versionOnDisk() === '0.1.1', "$c $loc");
    check('sito pubblico in manutenzione (503), admin accessibile', req('GET', '/')[0] === 503 && req('GET', '/admin/sistema')[0] === 200);
    [, $h] = req('GET', '/admin/sistema');
    req('POST', '/admin/sistema/ripristina-versione', ['_csrf' => csrf($h)]);
    check('ripristino versione → di nuovo 0.1.0, manutenzione finita', versionOnDisk() === '0.1.0' && req('GET', '/')[0] === 200 && str_contains($show(), 'ripristinata'));

    // Aggiornamento completo 0.1.1, poi 0.1.2.
    $upload("$work/r011/{$pkg}-update-0.1.1.zip");
    req('GET', '/admin/sistema/completa');
    $msg = $show();
    check('0.1.0 → 0.1.1 completato', str_contains($msg, 'Aggiornato da 0.1.0 a 0.1.1') && versionOnDisk() === '0.1.1', $msg);
    $upload("$work/r011/{$pkg}-update-0.1.1.zip");
    check('stessa versione di nuovo → rifiutata', str_contains($show(), 'non è più recente'));
    $upload("$work/r012/{$pkg}-update-0.1.2.zip");
    req('GET', '/admin/sistema/completa');
    check('0.1.1 → 0.1.2 completato', str_contains($show(), 'Aggiornato da 0.1.1 a 0.1.2'));
    [$c, $h] = req('GET', '/blog/sopravvivo/');
    check('contenuti, utenti e configurazione intatti dopo gli aggiornamenti', $c === 200 && str_contains($h, 'Sopravvivo agli aggiornamenti') && is_file("$site/app/config/config.php"));
    [, $h] = req('GET', '/admin/sistema');
    check('integrità file ok e backup pre-aggiornamento creato', str_contains($h, 'corrispondono alla versione 0.1.2') && str_contains($h, 'pre-aggiornamento-0.1.1'));

    echo "Backup e ripristino\n";
    req('POST', '/admin/sistema/backup', ['_csrf' => csrf($h), 'media' => '1']);
    $backups = glob("$site/app/storage/backups/backup-*.zip");
    check('backup creato in cartella privata', count($backups) === 1);
    $name = basename($backups[0] ?? 'x');
    check('backup non scaricabile direttamente via web', req('GET', "/app/storage/backups/$name")[0] === 403);
    [$c, $zipData] = req('GET', '/admin/sistema/backup/scarica?name=' . rawurlencode($name));
    check('download autenticato del backup', $c === 200 && str_starts_with($zipData, "PK"));
    $jar2 = $jar;
    $jar = "$work/anon.txt";
    check('download senza login → login', in_array(req('GET', '/admin/sistema/backup/scarica?name=' . rawurlencode($name))[0], [302, 303], true));
    $jar = $jar2;

    $pkgPdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pkgPdo->exec("DELETE FROM gf_entries WHERE slug = 'sopravvivo'");
    $pkgPdo->exec("UPDATE gf_settings SET value = 'Nome cambiato' WHERE name = 'site_name'");
    [, $h] = req('GET', '/admin/sistema');
    req('POST', '/admin/sistema/backup/ripristina', ['_csrf' => csrf($h), 'name' => $name]);
    $msg = $show();
    [$c] = req('GET', '/blog/sopravvivo/');
    check('ripristino: contenuto e impostazioni tornano', $c === 200 && $pkgPdo->query("SELECT value FROM gf_settings WHERE name = 'site_name'")->fetchColumn() !== 'Nome cambiato', $msg);
    check('backup di sicurezza creato prima del ripristino', count(glob("$site/app/storage/backups/pre-ripristino-*.zip")) === 1);
    check('utenti non toccati dal ripristino', (int) $pkgPdo->query('SELECT COUNT(*) FROM gf_users')->fetchColumn() === 1);

    // Backup malevolo: percorso fuori da media/uploads.
    $evil = "$work/evil-backup.zip";
    $z = new ZipArchive();
    $z->open($evil, ZipArchive::CREATE);
    $z->addFromString('data.json', json_encode(['format' => 'gf-backup-1', 'cms_version' => '0.1.0', 'tables' => []]));
    $z->addFromString('media/../../index.php', '<?php echo "pwned";');
    $z->close();
    [, $h] = req('GET', '/admin/sistema');
    req('POST', '/admin/sistema/backup/ripristina', ['_csrf' => csrf($h), 'backup' => new CURLFile($evil, 'application/zip', 'evil.zip')], true);
    check('backup con path traversal → rifiutato, dati intatti', str_contains($show(), 'non ammesso') && req('GET', '/blog/sopravvivo/')[0] === 200 && !str_contains((string) file_get_contents("$site/index.php"), 'pwned'));
} finally {
    if ($server) {
        proc_terminate($server);
        proc_close($server);
    }
    resetDb($pdo);
    getenv('KEEP_WORK') ? print("Cartella conservata: $work
") : rrmdir($work);
}

echo $fails ? "\n$fails test falliti\n" : "\nTutti i test superati\n";
exit($fails ? 1 : 0);
