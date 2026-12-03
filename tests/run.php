<?php
declare(strict_types=1);

/**
 * Test unitari e di integrazione (senza dipendenze esterne).
 * Uso: php tests/run.php [db-host db-port db-name db-user db-pass]   (DB di test: viene svuotato!)
 */
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Controllers\InstallController;
use GF\Core\Crypto;
use GF\Core\Database;
use GF\Core\HtmlCleaner;
use GF\Core\Migrator;
use GF\Core\RateLimiter;
use GF\Core\Router;
use GF\Core\Totp;

$fails = 0;
$count = 0;
function t(string $name, bool $ok): void
{
    global $fails, $count;
    $count++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fails += $ok ? 0 : 1;
}

echo "TOTP / Base32\n";
// Vettori RFC 6238 (SHA1, chiave ASCII "12345678901234567890"), troncati a 6 cifre.
$secret = Totp::base32Encode('12345678901234567890');
t('Base32 andata/ritorno', Totp::base32Decode($secret) === '12345678901234567890');
foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
    t("RFC 6238 t=$time", Totp::code($secret, intdiv($time, 30)) === $code);
}
$now = 1_700_000_000;
$step = intdiv($now, 30);
t('Verifica codice corrente', Totp::verify($secret, Totp::code($secret, $step), null, $now) === $step);
t('Finestra ±1 step', Totp::verify($secret, Totp::code($secret, $step - 1), null, $now) === $step - 1);
t('Fuori finestra rifiutato', Totp::verify($secret, Totp::code($secret, $step - 3), null, $now) === null);
t('Anti-replay: stesso step rifiutato', Totp::verify($secret, Totp::code($secret, $step), $step, $now) === null);
t('Formato non valido rifiutato', Totp::verify($secret, '12a456', null, $now) === null);
t('Segreto generato di 32 caratteri base32', (bool) preg_match('/^[A-Z2-7]{32}$/', Totp::generateSecret()));

echo "Crittografia\n";
$keyBackup = is_file(Crypto::keyFile()) ? file_get_contents(Crypto::keyFile()) : null;
Crypto::generateKeyFile();
$enc = Crypto::encrypt('segreto');
t('Cifra/decifra', Crypto::decrypt($enc) === 'segreto');
t('Nonce casuale (cifrati diversi)', Crypto::encrypt('segreto') !== $enc);
$tampered = substr($enc, 0, -2) . (substr($enc, -2) === 'AA' ? 'BB' : 'AA');
try {
    Crypto::decrypt($tampered);
    t('Manomissione rilevata', false);
} catch (\Throwable) {
    t('Manomissione rilevata', true);
}
t('Hash password Argon2id/bcrypt verificabile', password_verify('x', Crypto::hashPassword('x')));

echo "Policy password\n";
t('Corta rifiutata', InstallController::passwordProblem('Ab1!') !== null);
t('Poco varia rifiutata', InstallController::passwordProblem('abcdefghijklmn') !== null);
t('Contiene nome email rifiutata', InstallController::passwordProblem('Mario-2026!!', 'mario@x.it') !== null);
t('Robusta accettata', InstallController::passwordProblem('Prova-Sicura-2026!') === null);

echo "Router\n";
$r = new Router();
$r->get('/', fn () => 'home');
$r->get('/blog/{slug}', fn ($p) => $p['slug']);
$r->post('/form', fn () => 'post');
t('Rotta radice', ($r->match('GET', '/')[0])([]) === 'home');
t('Parametro slug e slash finale', ($r->match('GET', '/blog/ciao-mondo/')[1]['slug'] ?? '') === 'ciao-mondo');
t('Slug non valido non corrisponde', $r->match('GET', '/blog/../etc') === null);
t('Metodo non ammesso', $r->match('GET', '/form') === false);
t('Rotta inesistente', $r->match('GET', '/x/y/z') === null);

echo "Sanificazione HTML (XSS)\n";
$dirty = '<div class="elementor"><h1>Titolo</h1><p onclick="x()">Testo <a href="javascript:alert(1)">link</a> <a href="https://esempio.it">ok</a></p><script>alert(1)</script><img src="x" onerror="y()"><iframe src="//evil"></iframe><style>*{}</style></div>';
$clean = HtmlCleaner::clean($dirty);
t('Script rimossi', !str_contains($clean, 'script') && !str_contains($clean, 'alert'));
t('Attributi evento rimossi', !str_contains($clean, 'onclick') && !str_contains($clean, 'onerror'));
t('URL javascript: rimossi', !str_contains($clean, 'javascript:'));
t('iframe e style rimossi', !str_contains($clean, 'iframe') && !str_contains($clean, '<style'));
t('h1 convertito in h2', str_contains($clean, '<h2>Titolo</h2>'));
t('Wrapper div srotolati', !str_contains($clean, '<div'));
t('Link esterni con rel=noopener', str_contains($clean, 'rel="noopener"'));
t('Paragrafi vuoti o con soli <br> rimossi, <br> nel testo conservato', HtmlCleaner::clean('<p><br><br></p><p> <br/> </p><p>a<br>b</p>') === '<p>a<br>b</p>');
t('Riscrittura URL', str_contains(HtmlCleaner::clean('<img src="https://example.test/wp-content/uploads/a.jpg">', fn ($u) => str_replace('https://example.test/wp-content', '/media', $u)), 'src="/media/uploads/a.jpg"'));

echo "Rate limiter\n";
$rl = new RateLimiter(3, 60);
$k = 'test|' . bin2hex(random_bytes(4));
t('Entro il limite', $rl->hit($k) && $rl->hit($k) && $rl->hit($k));
t('Oltre il limite bloccato', !$rl->hit($k) && $rl->tooMany($k));
$rl->clear($k);
t('Reset dopo clear', !$rl->tooMany($k));

echo "Hardening (SECURITY_AUDIT.md)\n";
// SEC-04: schemi URL pericolosi negli href.
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', " java\tscript:alert(1)", 'data:text/html,x', 'vbscript:x'] as $bad) {
    t('safe_url rifiuta ' . json_encode($bad), safe_url($bad) === '');
}
foreach (['https://esempio.it/a?b=1', 'mailto:a@b.it', 'tel:+39123', '/media/cv.pdf', '#sezione', 'pagina/'] as $good) {
    t("safe_url ammette $good", safe_url($good) === $good);
}
t('encode_path neutralizza "\\" nel Location', encode_path('/\\2130706433/') === '/%5C2130706433/');
$parsed = GF\Admin\StructuredForm::parse(['items' => [['name' => 'x', 'url' => 'javascript:alert(1)']]], ['items' => [['name' => '', 'url' => '']]]);
t('StructuredForm: url javascript: scartato', ($parsed['items'][0]['url'] ?? null) === '');
// SEC-03: righe di un backup ripulite prima del ripristino.
$hasSan = method_exists(GF\Update\Backup::class, 'sanitizeRow');
$row = $hasSan ? GF\Update\Backup::sanitizeRow('gf_entries', ['title' => '<b>T</b>', 'body' => '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)>', 'data' => '{"url":"javascript:alert(1)"}', 'canonical' => 'javascript:x']) : [];
t('Backup: body ripulito', $hasSan && !str_contains($row['body'], 'script') && !str_contains($row['body'], 'onerror'));
t('Backup: url e canonical pericolosi rimossi', $hasSan && !str_contains((string) $row['data'], 'javascript') && $row['canonical'] === null && $row['title'] === 'T');
$page = $hasSan ? GF\Update\Backup::sanitizeRow('gf_pages', ['body' => '', 'data' => '{"intro":"<p onclick=\"x()\">a</p>","items":[{"url":"javascript:x","name":"<i>n</i>"}]}']) : [];
t('Backup: dati pagina ripuliti', $hasSan && !str_contains((string) $page['data'], 'onclick') && !str_contains((string) $page['data'], 'javascript') && !str_contains((string) $page['data'], '<i>'));
try {
    $hasSan && GF\Update\Backup::sanitizeRow('gf_media', ['path' => '../../app/config/config.php']);
    t('Backup: percorso media fuori da uploads rifiutato', false);
} catch (\RuntimeException) {
    t('Backup: percorso media fuori da uploads rifiutato', true);
}
// SEC-12: redirect a HTTPS quando il sito è configurato in HTTPS.
GF\Core\Config::set('app.url', 'https://esempio.test');
$_SERVER['HTTPS'] = 'off';
$_SERVER['QUERY_STRING'] = 'a=1';
$force = method_exists(GF\Core\App::class, 'forceHttps') ? GF\Core\App::forceHttps('/blog/') : null;
t('HTTP → 301 verso HTTPS', $force && $force->status === 301 && $force->headers['Location'] === 'https://esempio.test/blog/?a=1');
GF\Core\Config::set('app.url', 'http://localhost:8080');
t('Sito configurato in HTTP: nessun redirect', !method_exists(GF\Core\App::class, 'forceHttps') || GF\Core\App::forceHttps('/') === null);
unset($_SERVER['HTTPS'], $_SERVER['QUERY_STRING']);
// SEC-09: manifest enorme rifiutato prima di leggerlo in memoria.
$bomb = sys_get_temp_dir() . '/gf-bomb-' . bin2hex(random_bytes(3)) . '.zip';
$z = new ZipArchive();
$z->open($bomb, ZipArchive::CREATE);
$z->addFromString('manifest.json', str_repeat(' ', 3 * 1024 * 1024));
$z->addFromString('manifest.sig', base64_encode(str_repeat("\0", SODIUM_CRYPTO_SIGN_BYTES)));
$z->close();
[, $err] = GF\Update\Updater::verify($bomb, str_repeat("\1", SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES));
@unlink($bomb);
t('Aggiornamento: manifest sovradimensionato rifiutato', str_contains((string) $err, 'troppo grande'));

if (count($argv) >= 6) {
    echo "Database (migrazioni)\n";
    [$_, $host, $port, $name, $user, $pass] = $argv;
    $pdo = Database::connect(compact('host', 'port', 'name', 'user', 'pass'));
    Database::set($pdo);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query("SHOW TABLES LIKE 'gf\\_%'")->fetchAll(PDO::FETCH_COLUMN) as $tb) {
        $pdo->exec("DROP TABLE `$tb`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $m = new Migrator($pdo);
    $done = $m->migrate();
    t('Installazione pulita: migrazioni applicate', count($done) === count($m->available()));
    t('Seconda esecuzione: nessuna migrazione', $m->migrate() === []);
    // Ripresa dopo interruzione: rimuove il record della 002 e la riesegue (idempotente).
    $pdo->exec("DELETE FROM gf_migrations WHERE version LIKE '002%'");
    t('Ripresa sicura dopo interruzione', count($m->migrate()) === 1);
    // Il seed di EU-CMS è vuoto (le pagine le crea l'installer): la home può mancare, ma non duplicarsi.
    t('Seed non duplicato', (int) $pdo->query("SELECT COUNT(*) FROM gf_pages WHERE slug = 'home'")->fetchColumn() <= 1);
    t('Foreign key attive', (int) $pdo->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()")->fetchColumn() >= 5);
}

// La chiave usata dal test non deve alterare quella reale.
$keyBackup === null ? @unlink(Crypto::keyFile()) : file_put_contents(Crypto::keyFile(), $keyBackup);

echo "\n$count test, " . ($fails ? "$fails FALLITI" : 'tutti superati') . "\n";
exit($fails ? 1 : 0);
