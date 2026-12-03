<?php
declare(strict_types=1);

/**
 * Aggiornamento a LibreCMS su una COPIA dei dati di un sito esistente (database, configurazione, chiave, media).
 * Confronta prima/dopo: righe per tabella, account invariati, configurazione rilevata, URL della sitemap
 * del sito originale, redirect, file media e (per cs) l'accesso con le credenziali di sviluppo.
 * ATTENZIONE: azzera sites/eucms/.dev (config, storage, media) e ricrea il database eu_cms_up_<sito>.
 *
 * Uso: php tests/upgrade-eucms.php <gf|cs> [http://localhost:8085]
 * Richiede: sito originale in esecuzione (gf → :8090, cs → :8083; porte libere da altri progetti) e PORT=8085 bin/dev-server.sh eucms.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = dirname(__DIR__);
[$_, $src, $base] = $argv + [null, 'gf', 'http://localhost:8085'];
$sources = [
    'gf' => ['data' => "$root/app", 'media' => "$root/public/media", 'orig' => 'http://localhost:8090', 'creds' => null],
    'cs' => ['data' => "$root/sites/culturasommersa/.dev", 'media' => "$root/sites/culturasommersa/.dev/public/media",
        'orig' => 'http://localhost:8083', 'creds' => "$root/sites/culturasommersa/.dev/CREDENZIALI-DEV.txt"],
];
$S = $sources[$src] ?? exit("Sito non valido (gf|cs)\n");
$dev = "$root/sites/eucms/.dev";
$fails = 0;
function check(string $label, bool $ok, string $info = ''): void
{
    global $fails;
    $fails += $ok ? 0 : 1;
    echo ($ok ? ' ok  ' : ' FAIL ') . $label . ($ok || $info === '' ? '' : "  [$info]") . "\n";
}
function rrmdir(string $d): void
{
    if (!is_dir($d)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}
function rcopy(string $from, string $to): void
{
    @mkdir($to, 0777, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $dest = $to . substr($f->getPathname(), strlen($from));
        $f->isDir() ? @mkdir($dest, 0777, true) : copy($f->getPathname(), $dest);
    }
}
function get(string $url, ?string $jar = null, array $post = [], bool $head = false): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60, CURLOPT_NOBODY => $head]);
    if ($jar) {
        curl_setopt_array($ch, [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    }
    if ($post) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $raw = (string) curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    return [$code, substr($raw, $hs), $loc];
}

// --- Copia dei dati ---------------------------------------------------------------------------------
$cfg = require "$S[data]/config/config.php";
$srcDb = $cfg['db']['name'];
$db = "eu_cms_up_$src";
$pdo = new PDO('mysql:host=127.0.0.1;port=3307', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("DROP DATABASE IF EXISTS `$db`");
$pdo->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("CREATE USER IF NOT EXISTS 'eu_dev'@'127.0.0.1' IDENTIFIED BY 'eu_dev_local'");
$pdo->exec("GRANT ALL PRIVILEGES ON `$db`.* TO 'eu_dev'@'127.0.0.1'");
$bin = "$root/tools/mariadb/bin";
passthru("\"$bin/mariadb-dump.exe\" -h127.0.0.1 -P3307 -uroot --single-transaction --routines $srcDb | \"$bin/mariadb.exe\" -h127.0.0.1 -P3307 -uroot $db", $rc);
check("Copia del database $srcDb → $db", $rc === 0);

foreach (['config', 'storage', 'public/media'] as $d) {
    rrmdir("$dev/$d");
    @mkdir("$dev/$d", 0777, true);
}
foreach (['secret.key', 'installed.lock'] as $f) {
    copy("$S[data]/config/$f", "$dev/config/$f");
}
$cfg['db'] = ['name' => $db, 'user' => 'eu_dev', 'pass' => 'eu_dev_local'] + $cfg['db'];
$cfg['app']['url'] = $base;
file_put_contents("$dev/config/config.php", "<?php\nreturn " . var_export($cfg, true) . ";\n");
rcopy($S['media'], "$dev/public/media");

// --- Fotografia prima dell'aggiornamento -------------------------------------------------------------
$pdo->exec("USE `$db`");
$q = fn (string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
$tables = array_column($q("SHOW TABLES LIKE 'gf\\_%'"), 0);
$count = fn () => array_combine($tables, array_map(fn ($t) => (int) $q("SELECT COUNT(*) FROM `$t`")[0][0], $tables));
$before = $count();
$users = fn () => $q('SELECT id, email, role, password_hash, totp_secret_enc, totp_enabled FROM gf_users ORDER BY id');
$usersBefore = $users();
$entries = fn () => $q('SELECT id, type, slug, status, title, body FROM gf_entries ORDER BY id');
$entriesBefore = $entries();
$pages = fn () => $q('SELECT id, slug, status, title FROM gf_pages ORDER BY id');
$pagesBefore = $pages();
$redirects = $q('SELECT source, target, code FROM gf_redirects');
$media = array_column($q('SELECT path FROM gf_media ORDER BY id DESC LIMIT 20'), 0);
preg_match_all('#<loc>(.*?)</loc>#', get("$S[orig]/sitemap.xml")[1], $m);
$paths = array_map(fn ($u) => (string) parse_url(html_entity_decode($u), PHP_URL_PATH), $m[1]);
$origStatus = [];
foreach ($paths as $p) {
    $origStatus[$p] = get($S['orig'] . $p)[0];
}

// --- Aggiornamento ------------------------------------------------------------------------------------
// Con le credenziali (cs): accesso con l'account esistente e migrazioni dal pannello (Sistema, senza SSH).
// Senza (gf): migrazioni da riga di comando.
$jar = null;
if ($S['creds'] && is_file($S['creds'])) {
    require "$root/app/src/Core/Totp.php";
    $c = json_decode((string) file_get_contents($S['creds']), true);
    $jar = (string) tempnam(sys_get_temp_dir(), 'upjar');
    $csrf = fn (string $h) => preg_match('/name="_csrf" value="([^"]+)"/', $h, $mm) ? $mm[1] : '';
    get("$base/admin/login", $jar, ['_csrf' => $csrf(get("$base/admin/login", $jar)[1]), 'email' => $c['email'], 'password' => $c['password']]);
    get("$base/admin/login/2fa", $jar, ['_csrf' => $csrf(get("$base/admin/login/2fa", $jar)[1]), 'code' => GF\Core\Totp::code($c['secret'], intdiv(time(), 30))]);
    [$code, $h] = get("$base/admin/sistema", $jar);
    check('Sistema segnala le migrazioni in sospeso', $code === 200 && str_contains($h, '/admin/sistema/migrazioni'), (string) $code);
    [$code, , $loc] = get("$base/admin/sistema/migrazioni", $jar, ['_csrf' => $csrf($h)]);
    [, $h] = get("$base/admin/sistema", $jar);
    preg_match('/Migrazioni applicate: [^<]+/', $h, $mm);
    check('Migrazioni applicate dal pannello', $code === 303 && isset($mm[0]), "$code $loc");
    echo '      ' . ($mm[0] ?? '') . "\n";
    check('Backup del database prima delle migrazioni', (bool) glob("$dev/storage/backups/*pre-migrazioni*"));
} else {
    putenv('GF_SITE=eucms');
    exec("\"$root/tools/php/php.exe\" \"$root/bin/migrate.php\" 2>&1", $out, $rc);
    check('Migrazioni applicate', $rc === 0, implode(' ', $out));
    echo '      ' . implode("\n      ", $out) . "\n";
}

// --- Confronto ----------------------------------------------------------------------------------------
$after = $count();
$diff = array_filter($before, fn ($n, $t) => $after[$t] !== $n && !in_array($t, ['gf_migrations', 'gf_settings', 'gf_audit_log'], true), ARRAY_FILTER_USE_BOTH);
check('Righe invariate in tutte le tabelle (salvo migrazioni e impostazioni)', !$diff, json_encode($diff));
check('Nessuna impostazione o voce di audit rimossa', $after['gf_settings'] >= $before['gf_settings'] && $after['gf_audit_log'] >= $before['gf_audit_log']);
check('Account invariati (email, ruolo, password, 2FA)', $users() === $usersBefore);
check('Contenuti invariati (tipo, slug, stato, titolo, testo)', $entries() === $entriesBefore);
check('Pagine invariate', $pages() === $pagesBefore);
$set = fn (string $k) => $q("SELECT value FROM gf_settings WHERE name = '$k'")[0][0] ?? null;
$edition = $set('edition');
check('Configurazione rilevata', in_array($edition, ['portfolio', 'blog', 'podcast'], true), (string) $edition);
echo "      configurazione: $edition · moduli: " . $set('modules') . "\n";

$lost = [];
foreach ($origStatus as $p => $code) {
    $now = get($base . $p)[0];
    if ($now !== $code) {
        $lost[] = "$p $code→$now";
    }
}
check(count($origStatus) . ' URL della sitemap originale con lo stesso esito', !$lost, implode(', ', array_slice($lost, 0, 15)) . (count($lost) > 15 ? ' …' : ''));
$bad = [];
foreach ($redirects as [$from, $to, $code]) {
    [$c, , $loc] = get($base . $from);
    if ($c !== (int) $code || ($to !== null && !str_ends_with($loc, (string) $to))) {
        $bad[] = "$from → $c $loc";
    }
}
check(count($redirects) . ' redirect conservati', !$bad, implode(', ', array_slice($bad, 0, 10)));
$miss = array_filter($media, fn ($p) => get("$base/media/$p", null, [], true)[0] !== 200);
check(count($media) . ' file media raggiungibili', !$miss, implode(', ', array_slice($miss, 0, 5)));

if ($jar) {
    [$code, $h] = get("$base/admin", $jar);
    check('Accesso con l\'account esistente (password + 2FA)', $code === 200 && str_contains($h, '/admin/moduli'), (string) $code);
    [, $h] = get("$base/admin/sistema", $jar);
    check('Sistema: nessuna migrazione in sospeso', !str_contains($h, '/admin/sistema/migrazioni'));
}
echo $fails ? "\n$fails controlli falliti\n" : "\nTutti i controlli superati\n";
exit($fails ? 1 : 0);
