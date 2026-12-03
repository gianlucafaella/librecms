<?php
declare(strict_types=1);

/**
 * LibreCMS end-to-end: installazione pulita di una configurazione (portfolio | blog | podcast) e verifiche su
 * moduli, navigazione, branding, permessi del pannello, validazione dei file e catalogo audio.
 * ATTENZIONE: azzera sites/eucms/.dev (configurazione, storage, media) e ricrea il database indicato.
 *
 * Uso: php tests/e2e-eucms.php http://localhost:8085 <portfolio|blog|podcast> [db] [root-password]
 * Server: PORT=8085 bin/dev-server.sh eucms (MariaDB di sviluppo su 127.0.0.1:3307, utente root senza password).
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
putenv('GF_SITE=eucms');
$root = dirname(__DIR__);
[$_, $base, $edition, $dbName, $rootPass] = $argv + [null, 'http://localhost:8085', 'podcast', '', ''];
$base = rtrim((string) $base, '/');
in_array($edition, ['portfolio', 'blog', 'podcast', 'shop'], true) || exit("Configurazione non valida\n");
$dbName = $dbName ?: "eu_cms_$edition";
$dev = "$root/sites/eucms/.dev";

// --- Ambiente pulito -------------------------------------------------------------------------
function rrmdir(string $d): void
{
    if (!is_dir($d)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}
foreach (['config', 'storage', 'public/media/uploads'] as $d) {
    rrmdir("$dev/$d");
    @mkdir("$dev/$d", 0777, true);
}
@copy("$root/public/media/.htaccess", "$dev/public/media/.htaccess");
$rootPdo = new PDO('mysql:host=127.0.0.1;port=3307', 'root', (string) $rootPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rootPdo->exec("DROP DATABASE IF EXISTS `$dbName`");
$rootPdo->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$rootPdo->exec("CREATE USER IF NOT EXISTS 'eu_dev'@'127.0.0.1' IDENTIFIED BY 'eu_dev_local'");
$rootPdo->exec("GRANT ALL PRIVILEGES ON `$dbName`.* TO 'eu_dev'@'127.0.0.1'");

require "$root/app/src/Core/Totp.php";
use GF\Core\Totp;

$jar = (string) tempnam(sys_get_temp_dir(), 'eujar');
$fails = 0;

function req(string $method, string $path, array|string $post = [], ?string $cookieJar = null, array $headers = []): array
{
    global $base, $jar;
    $ch = curl_init(str_starts_with($path, 'http') ? $path : $base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookieJar ?? $jar, CURLOPT_COOKIEFILE => $cookieJar ?? $jar,
        CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 120, CURLOPT_HTTPHEADER => $headers]);
    if ($method === 'POST') {
        $multipart = is_array($post) && array_filter($post, fn ($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($post) || $multipart ? $post : http_build_query($post)); // stringa = corpo grezzo (webhook)
    }
    $raw = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    $h = substr($raw, 0, $info['header_size']);
    preg_match('/^Location:\s*(.+)$/mi', $h, $loc);
    return [$info['http_code'], substr($raw, $info['header_size']), trim($loc[1] ?? ''), $h];
}

function csrf(string $html): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

function check(string $label, bool $ok, string $extra = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : ' — ' . mb_substr($extra, 0, 300)) . "\n";
    $fails += $ok ? 0 : 1;
}

/** Contenuto di un file temporaneo per l'upload. */
function uploadFile(string $name, string $data): CURLFile
{
    $p = sys_get_temp_dir() . '/eu-' . bin2hex(random_bytes(4)) . '-' . $name;
    file_put_contents($p, $data);
    return new CURLFile($p, '', $name);
}

/** MP3 valido (MPEG-1 Layer III, 128 kbit/s, 44,1 kHz) di silenzio: circa 0,026 s per frame. */
function mp3(int $frames): string
{
    return 'ID3' . "\x04\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x64" . str_repeat("\x00", 413), $frames);
}

function png(int $w, int $h): string
{
    $im = imagecreatetruecolor($w, $h);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 40, 90));
    ob_start();
    imagepng($im);
    return (string) ob_get_clean();
}

echo "LibreCMS · installazione «{$edition}» su $base (database $dbName)\n";

// --- Installer ----------------------------------------------------------------------------------
[$c, , $loc] = req('GET', '/');
check('Sito non installato → /install/', $c === 302 && str_ends_with($loc, '/install/'));
[$c, $h] = req('GET', '/install/');
$tokenFile = "$dev/config/install-token.php";
check('Token generato sul server in app/config (file PHP non leggibile dal web)', is_file($tokenFile) && str_starts_with((string) file_get_contents($tokenFile), '<?php http_response_code(404); exit;'));
check('Il passo 1 guida passo passo verso il file del codice', str_contains($h, 'File Manager') && str_contains($h, 'install-token.php') && str_contains($h, 'Non trovi il file?'));
preg_match('/\b([2-9A-HJ-NP-Z]{4}(?:-[2-9A-HJ-NP-Z]{4}){3})\b/', (string) @file_get_contents($tokenFile), $m);
$token = $m[1] ?? '';
check('Codice breve e leggibile (16 caratteri a gruppi)', $token !== '');
// File cancellato per errore: ricaricando la pagina nasce un codice nuovo.
unlink($tokenFile);
[, $h] = req('GET', '/install/');
preg_match('/\b([2-9A-HJ-NP-Z]{4}(?:-[2-9A-HJ-NP-Z]{4}){3})\b/', (string) @file_get_contents($tokenFile), $m);
check('File cancellato: ricaricando nasce un codice nuovo', ($m[1] ?? '') !== '' && $m[1] !== $token);
$token = $m[1] ?? '';
[, $h2] = req('POST', '/install/', ['_csrf' => csrf($h), 'token' => 'sbagliato']);
check('Codice errato rifiutato', str_contains($h2, 'Codice non valido'));
[, $h] = req('GET', '/install/');
// Copiato in minuscolo e con spazi al posto dei trattini: deve valere lo stesso.
[$c, , $loc] = req('POST', '/install/', ['_csrf' => csrf($h), 'token' => ' ' . strtolower(str_replace('-', ' ', $token)) . ' ']);
check('Codice accettato anche in minuscolo e con spazi', str_ends_with($loc, '/install/2'), $loc);
[, $h] = req('GET', '/install/2');
[, , $loc] = req('POST', '/install/2', ['_csrf' => csrf($h)]);
check('Requisiti superati', str_ends_with($loc, '/install/3'), $loc);
[, $h] = req('GET', '/install/3');
[, , $loc] = req('POST', '/install/3', ['_csrf' => csrf($h), 'host' => '127.0.0.1', 'port' => 3307, 'name' => $dbName, 'user' => 'eu_dev', 'pass' => 'eu_dev_local', 'continue' => 1]);
check('Database collegato', str_ends_with($loc, '/install/4'), $loc);
[, $h] = req('GET', '/install/4');
[, $h2, $loc] = req('POST', '/install/4', ['_csrf' => csrf($h)]);
check('Migrazioni del core', str_ends_with($loc, '/install/5'), strip_tags($h2));
[, $h] = req('GET', '/install/5');
check('Scelta tra Portfolio, Blog, Podcast e Negozio', substr_count($h, 'name="edition"') === 4);
[, $h2] = req('POST', '/install/5', ['_csrf' => csrf($h), 'url' => $base, 'name' => 'Sito di prova', 'email' => 'admin@example.test', 'timezone' => 'Europe/Rome']);
check('Configurazione obbligatoria', str_contains($h2, 'Scegli la configurazione'));
[, $h] = req('GET', '/install/5');
[, , $loc] = req('POST', '/install/5', ['_csrf' => csrf($h), 'url' => $base, 'name' => 'Sito di prova', 'email' => 'admin@example.test', 'timezone' => 'Europe/Rome', 'edition' => $edition]);
check("Configurazione «{$edition}» salvata", str_ends_with($loc, '/install/6'), $loc);
$pass = 'Prova-Amministratore-2026!';
[, $h] = req('GET', '/install/6');
req('POST', '/install/6', ['_csrf' => csrf($h), 'phase' => 'account', 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => $pass, 'password2' => $pass]);
[, $h] = req('GET', '/install/6');
preg_match('#<p class="secret">([A-Z2-7 ]+)</p>#', $h, $m);
$secret = str_replace(' ', '', $m[1] ?? '');
$step = intdiv(time(), 30);
req('POST', '/install/6', ['_csrf' => csrf($h), 'phase' => 'totp', 'code' => Totp::code($secret, $step)]);
[, $h] = req('GET', '/install/6');
[, , $loc] = req('POST', '/install/6', ['_csrf' => csrf($h), 'phase' => 'codes', 'saved' => 1]);
check('Amministratore con 2FA', str_ends_with($loc, '/install/7'), $loc);
[, $h] = req('GET', '/install/7');
check('Verifica finale senza errori', !str_contains($h, 'is-fail'), strip_tags($h));
[, , $loc] = req('POST', '/install/7', ['_csrf' => csrf($h)]);
req('GET', '/install/8');
check('Installer bloccato dopo il completamento', req('GET', '/install/')[0] === 404);
clearstatcache();
check('Token e verificatore eliminati', !is_file($tokenFile) && !is_file("$dev/config/install.verifier"));

// --- Accesso -------------------------------------------------------------------------------------
require "$root/app/bootstrap.php";
GF\Core\Config::loadFile(CONFIG_PATH . '/config.php');
GF\Core\Database::set(GF\Core\Database::connect(GF\Core\Config::get('db')));
use GF\Core\Database as DB;

function login(string $email, string $password, string $secret, int $step, ?string $cookieJar = null): string
{
    $j = $cookieJar ?? (string) tempnam(sys_get_temp_dir(), 'eujar');
    [, $h] = req('GET', '/admin/login', [], $j);
    req('POST', '/admin/login', ['_csrf' => csrf($h), 'email' => $email, 'password' => $password], $j);
    [, $h] = req('GET', '/admin/login/2fa', [], $j);
    req('POST', '/admin/login/2fa', ['_csrf' => csrf($h), 'code' => Totp::code($secret, $step)], $j);
    return $j;
}
$admin = login('admin@example.test', $pass, $secret, $step + 1);
[$c, , $loc] = req('GET', '/admin', [], $admin);
check('Primo accesso: presentazione guidata', $c === 303 && str_ends_with($loc, '/admin/benvenuto'), "$c $loc");
$tourOk = true;
foreach ([1, 2, 3, 4, 5] as $p) {
    [$c, $h] = req('GET', "/admin/benvenuto?p=$p", [], $admin);
    $tourOk = $tourOk && $c === 200 && str_contains($h, 'class="brand-logo on-dark" src="/assets/img/librecms-logo-dark.svg"');
}
check('Guida: 5 passaggi con logo LibreCMS nel pannello', $tourOk);
$h2 = req('GET', '/admin/benvenuto?p=2', [], $admin)[1];
$expect = ['portfolio' => '/admin/contenuti/portfolio', 'blog' => '/admin/categorie', 'podcast' => '/admin/serie', 'shop' => '/admin/ordini'][$edition];
check('Guida: pannello della configurazione installata', str_contains($h2, $expect) && str_contains($h2, 'Come si pubblica'));
check('Guida: collegamento di Claude Code', str_contains($h, 'GF_API_TOKEN') && str_contains($h, '/admin/security#token') && str_contains($h, 'CLAUDE.md'));
req('POST', '/admin/benvenuto', ['_csrf' => csrf($h)], $admin);
[$c, $h] = req('GET', '/admin', [], $admin);
check('Accesso amministratore', $c === 200 && str_contains($h, 'Moduli') && str_contains($h, 'Aspetto') && str_contains($h, '/admin/benvenuto'), (string) $c);
$quick = ['portfolio' => [['portfolio', 'project', 'post'], []], 'blog' => [['post'], ['portfolio', 'project', 'song']], 'podcast' => [['podcast', 'song'], ['post', 'portfolio', 'project']], 'shop' => [[], ['post', 'portfolio', 'project', 'podcast', 'song']]][$edition];
check('Azioni rapide solo per i contenuti della configurazione',
    array_product(array_map(fn ($ty) => (int) str_contains($h, "/admin/contenuti/$ty/nuovo"), $quick[0])) === 1
    && !array_filter($quick[1], fn ($ty) => str_contains($h, "/admin/contenuti/$ty/nuovo")));
$t = fn (string $path) => csrf(req('GET', $path, [], $admin)[1]);

// Editor creato direttamente nel database: non deve gestire moduli e aspetto.
$edSecret = Totp::generateSecret();
DB::insert('gf_users', ['email' => 'editor@example.test', 'display_name' => 'Editor', 'password_hash' => GF\Core\Crypto::hashPassword($pass), 'role' => 'editor',
    'totp_secret_enc' => GF\Core\Crypto::encrypt($edSecret), 'totp_enabled' => 1, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
$editor = login('editor@example.test', $pass, $edSecret, intdiv(time(), 30));
check('Editor: Guida vietata (403)', req('GET', '/admin/benvenuto', [], $editor)[0] === 403);
check('Editor: Moduli vietato (403)', req('GET', '/admin/moduli', [], $editor)[0] === 403);
check('Editor: Aspetto vietato (403)', req('GET', '/admin/aspetto', [], $editor)[0] === 403);
check('Editor: menu del pannello senza Moduli e Aspetto', !str_contains(req('GET', '/admin', [], $editor)[1], '/admin/moduli'));
check('Anonimo: pannello → login', req('GET', '/admin/moduli', [], (string) tempnam(sys_get_temp_dir(), 'x'))[0] === 303);

// --- Moduli predefiniti e navigazione -------------------------------------------------------------
$info = SITE['editions'][$edition];
$saved = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true);
check('Moduli predefiniti della configurazione', $saved === $info['default'], json_encode($saved));
[$c, $h] = req('GET', '/admin/moduli', [], $admin);
check('Pagina Moduli: solo moduli compatibili', $c === 200 && substr_count($h, 'name="modules[]"') === count($info['modules']));
[$c, $home] = req('GET', '/');
check('Homepage pubblica', $c === 200 && str_contains($home, 'Sito di prova'), (string) $c);
check('Logo e favicon LibreCMS predefiniti', str_contains($home, '/assets/img/librecms-favicon.svg'));
preg_match('#/brand\.css\?v=([a-f0-9]+)#', $home, $m);
[$c, $css, , $hd] = req('GET', '/brand.css?v=' . ($m[1] ?? ''));
check('brand.css con i colori predefiniti', $c === 200 && str_contains($hd, 'text/css') && str_contains($css, '--brand: #2F5BEA'));
check('Asset LibreCMS', req('GET', '/assets/img/librecms-logo.svg')[0] === 200 && req('GET', '/assets/img/librecms-logo-dark.svg')[0] === 200 && req('GET', '/assets/js/eu.js')[0] === 200);

// --- Branding -------------------------------------------------------------------------------------
$tok = $t('/admin/aspetto');
[, , $loc] = req('POST', '/admin/aspetto', ['_csrf' => $tok, 'site_name' => 'Radio Prova', 'brand_primary' => '#C2185B', 'brand_accent' => '#00897B', 'logo' => uploadFile('logo.png', png(400, 120)), 'favicon' => uploadFile('icona.png', png(256, 256))], $admin);
[, $home] = req('GET', '/');
preg_match('#/brand\.css\?v=([a-f0-9]+)#', $home, $m);
$css = req('GET', '/brand.css?v=' . ($m[1] ?? ''))[1];
check('Nome del sito cambiato dal pannello', str_contains($home, 'Radio Prova'));
check('Colori nel CSS del marchio (con varianti a contrasto)', str_contains($css, '--brand: #C2185B') && str_contains($css, '--accent-2: #00897B') && str_contains($css, '--accent-btn:'));
check('Logo e favicon caricati (WebP ricodificati)', (bool) preg_match('#class="brand-logo" src="/media/uploads/[^"]+\.webp"#', $home) && (bool) preg_match('#rel="icon" href="/media/uploads/[^"]+\.webp"#', $home));
$svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
[, , $loc] = req('POST', '/admin/aspetto', ['_csrf' => $t('/admin/aspetto'), 'site_name' => 'Radio Prova', 'logo' => uploadFile('logo.svg', $svg)], $admin);
$err = req('GET', '/admin/aspetto', [], $admin)[1];
check('SVG come logo rifiutato', str_contains($err, 'Logo:') && !DB::value("SELECT COUNT(*) FROM gf_media WHERE path LIKE '%.svg'"));
req('POST', '/admin/aspetto', ['_csrf' => $t('/admin/aspetto'), 'site_name' => 'Radio Prova', 'brand_primary' => 'rosso'], $admin);
check('Colore non valido rifiutato', str_contains(req('GET', '/admin/aspetto', [], $admin)[1], 'Colore principale non valido'));
req('POST', '/admin/aspetto', ['_csrf' => $t('/admin/aspetto'), 'site_name' => 'Sito di prova', 'brand_primary' => '#2F5BEA', 'brand_accent' => '#F5B700', 'reset_logo' => 1, 'reset_favicon' => 1], $admin);
check('Ripristino del marchio LibreCMS', str_contains(req('GET', '/')[1], '/assets/img/librecms-favicon.svg'));

// --- Upload: validazione --------------------------------------------------------------------------
$upload = function (string $name, string $data) use ($admin, $t): ?array {
    req('POST', '/admin/media', ['_csrf' => $t('/admin/media'), 'files[0]' => uploadFile($name, $data)], $admin);
    $row = DB::one('SELECT id, path, mime, title FROM gf_media ORDER BY id DESC LIMIT 1');
    return $row && $row['title'] === pathinfo($name, PATHINFO_FILENAME) ? $row : null;
};
check('Script travestito da immagine rifiutato', $upload('finto.png', "<?php echo 'x'; ?>") === null);
check('File .php rifiutato', $upload('shell.php', "<?php echo 'x'; ?>") === null);

// --- Configurazione ------------------------------------------------------------------------------
$toggle = function (array $modules) use ($admin, $t): void {
    req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'modules' => $modules], $admin);
};
$saveEntry = function (string $type, array $fields) use ($admin, $t): int {
    [, , $loc] = req('POST', "/admin/contenuti/$type/nuovo", ['_csrf' => $t("/admin/contenuti/$type/nuovo"), 'status' => 'published', 'published_at' => date('Y-m-d\TH:i', time() - 120)] + $fields, $admin);
    return preg_match('#/(\d+)$#', $loc, $m) ? (int) $m[1] : 0;
};

if ($edition === 'portfolio') {
    foreach (['/portfolio/', '/progetti/', '/profilo/', '/blog/', '/contatti/', '/cv/'] as $p) {
        check("Pagina $p", req('GET', $p)[0] === 200);
    }
    check('Niente podcast nel portfolio', req('GET', '/podcast/')[0] === 404 && req('GET', '/brani/')[0] === 404);
    $id = $saveEntry('portfolio', ['title' => 'Cliente Prova - Sito web', 'body' => '<p>Lavoro di prova.</p>']);
    check('Lavoro pubblicato dal pannello', $id > 0 && str_contains(req('GET', '/portfolio/')[1], 'Cliente Prova'));
    $toggle([]);
    check('Menu disattivato: navigazione dalle pagine, sito raggiungibile', req('GET', '/')[0] === 200 && req('GET', '/admin/menu', [], $admin)[0] === 404);
    $toggle(['menu', 'embeds']);
}

if ($edition === 'blog') {
    check('Archivio articoli', req('GET', '/blog/')[0] === 200);
    check('Podcast spento di default: /podcast/ non pubblico', req('GET', '/podcast/')[0] === 404);
    check('Menu senza la voce Podcast', !str_contains(req('GET', '/')[1], 'href="/podcast/"'));
    $id = $saveEntry('post', ['title' => 'Primo articolo di prova', 'body' => '<p>Testo.</p>']);
    check('Articolo pubblicato', $id > 0 && str_contains(req('GET', '/blog/')[1], 'Primo articolo di prova'));
    [$c] = req('POST', '/admin/categorie', ['_csrf' => $t('/admin/categorie'), 'name' => 'Cultura'], $admin);
    check('Categorie (modulo predefinito)', $c === 303 && DB::value("SELECT COUNT(*) FROM gf_terms WHERE taxonomy = 'category' AND slug = 'cultura'"));
    $toggle(array_merge($info['default'], ['podcast']));
    check('Podcast attivato: migrazione applicata', (bool) DB::value("SELECT version FROM gf_migrations WHERE version = 'podcast/001_series'"));
    check('Podcast attivato: archivio e feed pubblici', req('GET', '/podcast/')[0] === 200 && req('GET', '/podcast/feed.xml')[0] === 200);
    check('Podcast attivato: voce di menu', str_contains(req('GET', '/')[1], 'href="/podcast/"'));
    $ep = $saveEntry('podcast', ['title' => 'Episodio del blog', 'body' => '<p>Note.</p>']);
    check('Episodio pubblicato', $ep > 0 && req('GET', '/podcast/episodio-del-blog/')[0] === 200);
    $toggle($info['default']);
    check('Podcast spento: pagine e feed non pubblici', req('GET', '/podcast/')[0] === 404 && req('GET', '/podcast/episodio-del-blog/')[0] === 404 && req('GET', '/podcast/feed.xml')[0] === 404);
    check('Podcast spento: episodio conservato nel database', (bool) DB::value("SELECT id FROM gf_entries WHERE type = 'podcast' AND slug = 'episodio-del-blog'"));
    check('Podcast spento: sezione del pannello non raggiungibile', req('GET', '/admin/contenuti/podcast', [], $admin)[0] === 404);
    $toggle(array_merge($info['default'], ['podcast']));
    check('Podcast riattivato: episodio di nuovo pubblico', req('GET', '/podcast/episodio-del-blog/')[0] === 200);
    $toggle(array_merge($info['default'], ['podcast', 'stripe', 'inesistente', 'music']));
    $saved = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true);
    check('Moduli non compatibili ignorati', !in_array('inesistente', $saved, true) && !in_array('music', $saved, true) && in_array('stripe', $saved, true));
    $toggle(array_merge($info['default'], ['pdf']));
    $saved = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true);
    check('PDF senza mPDF: modulo non attivabile e segnalato', !in_array('pdf', $saved, true) && str_contains(req('GET', '/admin/moduli', [], $admin)[1], 'richiede la libreria mPDF'));
}

if ($edition === 'shop') {
    foreach (['/negozio/', '/carrello/', '/account/', '/chi-siamo/', '/contatti/'] as $p) {
        check("Pagina $p", req('GET', $p)[0] === 200);
    }
    $home = req('GET', '/')[1];
    check('Menu del negozio con Account e Carrello', str_contains($home, 'href="/account/"') && str_contains($home, 'href="/carrello/"'));
    check('Condizioni di vendita in bozza (da completare)', req('GET', '/condizioni-di-vendita/')[0] === 404
        && DB::value("SELECT status FROM gf_pages WHERE slug = 'condizioni-di-vendita'") === 'draft');
    check('Guida di benvenuto con i passi del negozio', str_contains(req('GET', '/admin/benvenuto?p=2', [], $admin)[1], '/admin/ordini'));
}

if ($edition === 'podcast') {
    check('Niente blog nella configurazione Podcast', req('GET', '/blog/')[0] === 404 && req('GET', '/admin/contenuti/post', [], $admin)[0] === 404);
    $mp3 = $upload('sigla.mp3', mp3(2400));
    check('MP3 caricato con estensione decisa dal server', $mp3 && $mp3['mime'] === 'audio/mpeg' && str_ends_with($mp3['path'], '.mp3'), json_encode($mp3));
    check('Script travestito da .mp3 rifiutato', $upload('finto.mp3', "<?php echo 'x'; ?>\n") === null);
    $cover = $upload('copertina.png', png(600, 600));
    [, , $loc] = req('POST', '/admin/serie', ['_csrf' => $t('/admin/serie'), 'name' => 'Storie dal Nord'], $admin);
    $seriesId = preg_match('#/(\d+)$#', $loc, $m) ? (int) $m[1] : 0;
    req('POST', "/admin/serie/$seriesId", ['_csrf' => $t("/admin/serie/$seriesId"), 'name' => 'Storie dal Nord', 'slug' => 'storie-dal-nord', 'description' => 'Racconti di viaggio.', 'cover_media_id' => $cover['id'] ?? 0], $admin);
    [, , $loc] = req('POST', '/admin/artisti', ['_csrf' => $t('/admin/artisti'), 'name' => 'Lumen Trio'], $admin);
    $artistId = preg_match('#/(\d+)$#', $loc, $m) ? (int) $m[1] : 0;
    check('Serie e artista creati', $seriesId > 0 && $artistId > 0);
    $audio = '/media/' . ($mp3['path'] ?? '');
    $ep = $saveEntry('podcast', ['title' => 'Il fiordo', 'body' => '<p>Primo episodio.</p>', 'data_audio' => $audio, 'data_duration' => '01:02', 'data_episode' => 1, 'audio_terms_sent' => 1, 'audio_terms' => [(string) $seriesId]]);
    $song = $saveEntry('song', ['title' => 'Luce di marzo', 'body' => '', 'data_audio' => $audio, 'data_duration' => '01:02', 'audio_terms_sent' => 1, 'audio_terms' => [(string) $artistId]]);
    check('Episodio e brano pubblicati', $ep > 0 && $song > 0);
    $bad = $saveEntry('song', ['title' => 'Brano insicuro', 'data_audio' => 'http://esempio.test/a.mp3']);
    check('Audio non https rifiutato', $bad === 0);
    [$c, $home] = req('GET', '/');
    check('Catalogo: serie, episodi, brani, artisti in homepage', $c === 200 && str_contains($home, 'Storie dal Nord') && str_contains($home, 'Il fiordo') && str_contains($home, 'Luce di marzo') && str_contains($home, 'Lumen Trio'));
    check('Copertina della serie usata dall’episodio', str_contains($home, '/media/' . ($cover['path'] ?? 'x')));
    check('Player e navigazione interna attivi', str_contains($home, 'data-player') && str_contains($home, 'data-spa') && str_contains($home, '/assets/js/eu.js'));
    preg_match_all('/data-track="([^"]+)"/', $home, $mm);
    $tracks = array_map(fn ($j) => json_decode(html_entity_decode($j, ENT_QUOTES), true), $mm[1]);
    check('Tracce con audio, titolo, autore e link', count($tracks) >= 2 && $tracks[0]['src'] === $audio && in_array('Lumen Trio', array_column($tracks, 'by'), true), json_encode($tracks));
    check('Pagina della serie', str_contains(req('GET', '/serie/storie-dal-nord/')[1], 'Il fiordo'));
    check('Pagina dell’artista e elenco artisti', str_contains(req('GET', '/artisti/lumen-trio/')[1], 'Luce di marzo') && str_contains(req('GET', '/artisti/')[1], 'Lumen Trio'));
    [$c, $ph] = req('GET', '/podcast/il-fiordo/');
    check('Dettaglio episodio con Ascolta e coda', $c === 200 && str_contains($ph, 'data-play') && str_contains($ph, 'data-enqueue') && str_contains($ph, 'href="/serie/storie-dal-nord/"'));
    check('Dettaglio brano con artista', str_contains(req('GET', '/brani/luce-di-marzo/')[1], 'href="/artisti/lumen-trio/"'));
    check('Ricerca per titolo', str_contains(req('GET', '/cerca/?q=fiordo')[1], 'Il fiordo'));
    check('Ricerca per artista', str_contains(req('GET', '/cerca/?q=lumen')[1], 'Luce di marzo'));
    check('Ricerca senza risultati', str_contains(req('GET', '/cerca/?q=zzzz')[1], 'Nessun risultato'));
    check('Ricerca con caratteri speciali', req('GET', '/cerca/?q=' . rawurlencode('<script>%_'))[0] === 200 && !str_contains(req('GET', '/cerca/?q=' . rawurlencode('<script>'))[1], '<script>«'));
    check('Feed RSS degli episodi', str_contains(req('GET', '/podcast/feed.xml')[1], '<enclosure url="' . $base . $audio));
    [, $ah, , $ahd] = req('GET', $audio);
    check('File audio servito', strlen($ah) > 100000 && str_contains($ahd, 'audio/mpeg'));
    check('CSP consente media-src', str_contains(req('GET', '/')[3], "media-src 'self' https:"));
    $toggle(['podcast', 'menu']);
    check('Musica spenta: brani e artisti non pubblici', req('GET', '/brani/')[0] === 404 && req('GET', '/brani/luce-di-marzo/')[0] === 404 && req('GET', '/artisti/')[0] === 404 && req('GET', '/artisti/lumen-trio/')[0] === 404);
    $home = req('GET', '/')[1];
    check('Musica spenta: niente brani in homepage né voci di menu', !str_contains($home, 'Luce di marzo') && !str_contains($home, 'href="/brani/"') && !str_contains($home, 'href="/artisti/"'));
    check('Musica spenta: brano e artista conservati', (bool) DB::value("SELECT id FROM gf_entries WHERE slug = 'luce-di-marzo'") && (bool) DB::value("SELECT id FROM gf_terms WHERE slug = 'lumen-trio'"));
    check('Musica spenta: la ricerca non trova i brani', !str_contains(req('GET', '/cerca/?q=luce')[1], 'Luce di marzo'));
    check('Musica spenta: pannello Artisti non raggiungibile', req('GET', '/admin/artisti', [], $admin)[0] === 404);
    $toggle(['podcast', 'music', 'menu']);
    check('Musica riattivata', req('GET', '/brani/luce-di-marzo/')[0] === 200);
}

// --- 0.2.0: editor della homepage, pagine nuove, privacy e cookie policy generate -----------------
$homeId = (int) DB::value("SELECT id FROM gf_pages WHERE slug = 'home'");
$key = $edition === 'portfolio' ? 'about' : 'intro';
req('POST', "/admin/pagine/$homeId", ['_csrf' => $t("/admin/pagine/$homeId"), 'title' => 'Homepage', 'data' => [$key => '<p>Testo <strong>in grassetto</strong></p>']], $admin);
$home = req('GET', '/')[1];
check('Homepage: testo dell’editor visuale reso come HTML', str_contains($home, '<strong>in grassetto</strong>') && !str_contains($home, '&lt;p&gt;'));
[$c, , $loc] = req('POST', '/admin/pagine', ['_csrf' => $t('/admin/pagine'), 'title' => 'Servizi offerti'], $admin);
$pid = (int) basename($loc);
check('Nuova pagina creata come bozza', $c === 303 && $pid > 0 && req('GET', '/servizi-offerti/')[0] === 404, $loc);
req('POST', "/admin/pagine/$pid", ['_csrf' => $t("/admin/pagine/$pid"), 'title' => 'Servizi offerti', 'slug' => 'servizi-offerti', 'body' => '<p>Cosa facciamo</p>', 'status' => 'published'], $admin);
check('Nuova pagina pubblicata e proposta nel menu', str_contains(req('GET', '/servizi-offerti/')[1], 'Cosa facciamo') && str_contains(req('GET', '/admin/menu', [], $admin)[1], 'value="/servizi-offerti/"'));
req('POST', "/admin/pagine/$pid", ['_csrf' => $t("/admin/pagine/$pid"), 'delete' => '1'], $admin);
check('Pagina eliminata', req('GET', '/servizi-offerti/')[0] === 404 && !DB::value('SELECT id FROM gf_pages WHERE id = ?', [$pid]));
$privacyId = (int) DB::value("SELECT id FROM gf_pages WHERE slug = 'privacy-policy'");
check('Pagine di sistema e legali non eliminabili', !str_contains(req('GET', "/admin/pagine/$homeId", [], $admin)[1], 'Elimina pagina') && !str_contains(req('GET', "/admin/pagine/$privacyId", [], $admin)[1], 'Elimina pagina'));
$cp = req('GET', '/cookie-policy/')[1];
check('Cookie policy generata all’installazione: niente profilazione', str_contains($cp, 'non effettua profilazione') && str_contains($cp, 'eu_sid'));
req('POST', '/admin/impostazioni', ['_csrf' => $t('/admin/impostazioni'), 'site_name' => (string) DB::value("SELECT value FROM gf_settings WHERE name = 'site_name'"),
    'legal_owner' => 'Studio Prova & C.', 'legal_address' => 'Via Roma 1, Milano', 'legal_email' => 'privacy@example.org', 'legal_auto' => '1'], $admin);
$pp = req('GET', '/privacy-policy/')[1];
check('Privacy policy generata dai dati del titolare', str_contains($pp, 'Studio Prova &amp; C.') && str_contains($pp, 'privacy@example.org') && str_contains($pp, 'non effettua profilazione') && str_contains($pp, 'English version'));
req('POST', '/admin/impostazioni', ['_csrf' => $t('/admin/impostazioni'), 'site_name' => 'x', 'legal_owner' => 'Altro titolare'], $admin);
check('Generazione automatica spenta: pagina non toccata', str_contains(req('GET', '/privacy-policy/')[1], 'Studio Prova'));

// --- 0.3.0: aree attivabili dopo l'installazione, senza sovrascrivere --------------------------------
$area = ['portfolio' => 'podcast', 'blog' => 'portfolio', 'podcast' => 'blog', 'shop' => 'blog'][$edition];
$archives = ['portfolio' => ['/portfolio/', '/progetti/'], 'blog' => ['/blog/'], 'podcast' => ['/podcast/', '/brani/']][$area];
$areasNow = fn () => json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'areas'"), true);
$contactId = (int) DB::value("SELECT id FROM gf_pages WHERE slug = 'contatti'");
req('POST', "/admin/pagine/$contactId", ['_csrf' => $t("/admin/pagine/$contactId"), 'title' => 'Scrivimi', 'status' => 'published', 'data' => ['intro' => '<p>Testo personale</p>']], $admin);
$pageSql = 'SELECT id, slug, title, template, body, data, status, in_menu, sort, updated_at FROM gf_pages ORDER BY id';
$entrySql = 'SELECT id, type, slug, title, body, data, status, updated_at FROM gf_entries ORDER BY id';
$snapPages = DB::all($pageSql);
$snapEntries = DB::all($entrySql);
$snapMenu = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'menu'"), true);
$snapModules = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true);
foreach ($archives as $p) {
    check("Area «{$area}» spenta: $p non pubblico", req('GET', $p)[0] === 404);
}
check('Pagina Moduli: area attivabile', str_contains(req('GET', '/admin/moduli', [], $admin)[1], 'name="area" value="' . $area . '"'));
[$c] = req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'area' => $area], $editor);
check('Editor: attivazione area vietata', $c !== 303 && $areasNow() === null);
[$c] = req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'area' => $area], $admin);
check("Area «{$area}» attivata", $c === 303 && $areasNow() === [$area]);
$oldIds = array_column($snapPages, 'id');
$after = array_values(array_filter(DB::all($pageSql), fn ($r) => in_array($r['id'], $oldIds, true)));
check('Pagine esistenti identiche (titoli, testi, dati, stato)', $after === $snapPages);
check('Contenuti esistenti identici', DB::all($entrySql) === $snapEntries);
$menu = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'menu'"), true);
check('Menu esistente conservato, voci nuove in coda', array_slice($menu, 0, count($snapMenu)) === $snapMenu && count($menu) > count($snapMenu), json_encode($menu));
$modules = json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true);
check('Moduli già attivi conservati', !array_diff($snapModules, $modules));
foreach ($archives as $p) {
    check("Area «{$area}»: $p pubblico", req('GET', $p)[0] === 200);
}
$type = ['portfolio' => 'portfolio', 'blog' => 'post', 'podcast' => 'podcast'][$area];
$nid = $saveEntry($type, ['title' => 'Contenuto della nuova area', 'body' => '<p>Nuovo.</p>']);
check('Contenuto pubblicato nella nuova area', $nid > 0 && str_contains(req('GET', $archives[0])[1], 'Contenuto della nuova area'));
check('Homepage personalizzata invariata', str_contains(req('GET', '/')[1], 'Testo <strong>in grassetto</strong>'));
check('Contatti personalizzati non sovrascritti', str_contains(req('GET', '/contatti/')[1], 'Testo personale'));
req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'area' => $area], $admin);
req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'area' => 'inesistente'], $admin);
check('Area già attiva o sconosciuta: rifiutata', $areasNow() === [$area]);
$toggle($modules);
check('Salvataggio moduli: moduli della nuova area mantenuti', json_decode((string) DB::value("SELECT value FROM gf_settings WHERE name = 'modules'"), true) === $modules);

// --- 0.3.0: email (SMTP e OAuth Microsoft/Google) con finti server locali ---------------------------
// Il server del CMS va avviato con GF_OAUTH_TOKEN_URL=http://127.0.0.1:8094/token.
$mailLog = (string) tempnam(sys_get_temp_dir(), 'smtp');
$php = PHP_BINARY;
$smtpProc = proc_open([$php, "$root/tests/smtp-mock.php", '2526', $mailLog], [], $pp);
$oauthProc = proc_open([$php, '-S', '127.0.0.1:8094', "$root/tests/oauth-mock.php"], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp);
usleep(800000);
$mails = function () use ($mailLog): array {
    return array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", (string) file_get_contents($mailLog))));
};
// Salvare le impostazioni richiede un'identità confermata da poco: nuovo accesso con un codice TOTP non ancora usato.
while (intdiv(time(), 30) <= $step + 1) {
    sleep(1);
}
$admin = login('admin@example.test', $pass, $secret, intdiv(time(), 30));
$t = fn (string $path) => csrf(req('GET', $path, [], $admin)[1]);
$setting = fn (string $k) => (string) DB::value('SELECT value FROM gf_settings WHERE name = ?', [$k]);
$mailForm = fn (array $f) => req('POST', '/admin/email', $f + ['_csrf' => $t('/admin/email'), 'action' => 'save', 'mail_transport' => 'smtp', 'mail_from' => 'negozio@example.test',
    'mail_from_name' => 'Negozio «Prova»', 'smtp_host' => '127.0.0.1', 'smtp_port' => '2526', 'smtp_secure' => 'none', 'smtp_auth' => 'password', 'smtp_user' => 'mailer@example.test'], $admin);
$flash = fn () => req('GET', '/admin/email', [], $admin)[1];
$sendTest = fn () => req('POST', '/admin/email', ['_csrf' => $t('/admin/email'), 'action' => 'test'], $admin);

[$c, $h] = req('GET', '/admin/email', [], $admin);
check('Pagina Email con URI di reindirizzamento OAuth', $c === 200 && str_contains($h, $base . '/admin/email/oauth') && str_contains($h, 'href="/admin/email"'));
check('Editor: pagina Email vietata', req('GET', '/admin/email', [], $editor)[0] === 403);
$mailForm(['smtp_pass' => 'segreta']);
check('Password SMTP salvata cifrata', $setting('smtp_pass') !== '' && !str_contains($setting('smtp_pass'), 'segreta') && !str_contains($flash(), 'segreta'));
$sendTest();
$m = $mails()[0] ?? [];
check('Prova SMTP con password: messaggio consegnato', ($m['auth'] ?? '') === 'PLAIN' && $m['to'] === ['admin@example.test'] && $m['from'] === 'negozio@example.test', json_encode($m));
check('Intestazioni: oggetto e mittente codificati, testo e HTML', str_contains($m['data'] ?? '', 'Subject: ') && str_contains($m['data'] ?? '', '=?UTF-8?B?') && str_contains($m['data'] ?? '', 'multipart/alternative') && str_contains($flash(), 'Messaggio di prova inviato'));
$mailForm(['smtp_pass' => 'sbagliata']);
$sendTest();
check('Password errata: errore mostrato, nulla inviato', count($mails()) === 1 && str_contains($flash(), 'non accettati'));
$mailForm(['smtp_pass' => 'segreta', 'mail_from_name' => "Negozio\r\nBcc: intruso@example.test"]);
$sendTest();
$m = $mails()[1] ?? [];
check('Nome mittente con a capo: nessuna intestazione iniettata', $m && !preg_match('/^Bcc:/mi', $m['data']) && $m['to'] === ['admin@example.test']);
$mailForm(['smtp_pass' => '', 'smtp_host' => 'http://x', 'mail_from' => 'non-valido']);
check('Impostazioni non valide rifiutate', $setting('smtp_host') === '127.0.0.1' && $setting('mail_from') === 'negozio@example.test');

// OAuth (Gmail): consenso, ritorno senza cookie, scambio del codice con PKCE, invio XOAUTH2, rotazione del refresh token.
$mailForm(['smtp_auth' => 'google', 'oauth_client_id' => 'cid', 'oauth_client_secret' => 'csec']);
[$c, , $loc] = req('POST', '/admin/email', ['_csrf' => $t('/admin/email'), 'action' => 'connect', 'provider' => 'google'], $admin);
parse_str((string) parse_url($loc, PHP_URL_QUERY), $q);
check('Collega: reindirizzamento al consenso Google con PKCE', $c === 303 && str_starts_with($loc, 'https://accounts.google.com/') && ($q['client_id'] ?? '') === 'cid'
    && ($q['code_challenge_method'] ?? '') === 'S256' && strlen($q['state'] ?? '') === 32 && ($q['access_type'] ?? '') === 'offline' && ($q['redirect_uri'] ?? '') === $base . '/admin/email/oauth', $loc);
[$c, $h, , $hd] = req('GET', '/admin/email/oauth?code=codice-ok&state=' . ($q['state'] ?? ''), [], (string) tempnam(sys_get_temp_dir(), 'x'));
check('Ritorno dal provider: pagina ponte senza sessione nuova', $c === 200 && str_contains($h, 'url=/admin/email/oauth/fine?code=codice-ok&amp;state=') && !preg_match('/^Set-Cookie:/mi', $hd));
[$c] = req('GET', '/admin/email/oauth/fine?code=codice-ok&state=' . ($q['state'] ?? ''), [], $admin);
check('Account collegato: refresh token cifrato, indirizzo dall’id_token', $c === 303 && $setting('oauth_user') === 'negozio@example.test' && $setting('oauth_refresh') !== '' && !str_contains($setting('oauth_refresh'), 'ref-1'), preg_match('#class="alert[^"]*"[^>]*>(.*?)<#s', $flash(), $fm) ? $fm[1] : '');
$enc = $setting('oauth_refresh');
req('GET', '/admin/email/oauth/fine?code=codice-ok&state=' . ($q['state'] ?? ''), [], $admin);
check('State già usato: rifiutato', str_contains($flash(), 'scaduto o non valido'));
$sendTest();
$m = $mails()[2] ?? [];
check('Invio con XOAUTH2 a nome dell’account collegato', ($m['auth'] ?? '') === 'XOAUTH2' && ($m['user'] ?? '') === 'negozio@example.test', json_encode($m));
check('Refresh token ruotato e salvato', $setting('oauth_refresh') !== $enc);
req('POST', '/admin/email', ['_csrf' => $t('/admin/email'), 'action' => 'connect', 'provider' => 'google'], $admin);
req('GET', '/admin/email/oauth/fine?code=codice-ok&state=' . str_repeat('0', 32), [], $admin);
check('State falso: rifiutato', str_contains($flash(), 'scaduto o non valido') && $setting('oauth_user') === 'negozio@example.test');
req('POST', '/admin/email', ['_csrf' => $t('/admin/email'), 'action' => 'disconnect'], $admin);
$sendTest();
check('Scollegato: niente invio, errore chiaro', $setting('oauth_refresh') === '' && count($mails()) === 3 && str_contains($flash(), 'non collegato'));
check('Registro: nessun destinatario né segreto', !DB::value("SELECT COUNT(*) FROM gf_audit_log WHERE action LIKE 'mail.%' AND (detail LIKE '%@%' OR detail LIKE '%segreta%' OR detail LIKE '%csec%')"));
proc_terminate($smtpProc);
proc_terminate($oauthProc);
@unlink($mailLog);

// --- 0.3.0: builder visuale delle pagine ------------------------------------------------------------
[, , $loc] = req('POST', '/admin/pagine', ['_csrf' => $t('/admin/pagine'), 'title' => 'Pagina builder'], $admin);
$bid = (int) basename($loc);
[$c, $h] = req('GET', "/admin/pagine/$bid", [], $admin);
check('Editor pagina: scelta classico/builder e schema dei componenti', $c === 200 && str_contains($h, 'name="mode" value="builder"') && str_contains($h, 'data-builder-schema') && str_contains($h, '"slider"') && str_contains($h, '/assets/js/builder.js') && str_contains($h, '"layouts":["1",'));
$evil = [
    ['layout' => '9-9', 'bg' => 'image', 'bg_image' => 'https://evil.test/x.png', 'columns' => [['widgets' => [
        ['type' => 'hero', 'title' => 'Benvenuti nel builder', 'text' => "Riga 1\nRiga 2", 'label' => 'Scopri', 'url' => '/contatti/', 'image' => '/media/uploads/x.webp', 'height' => 'enorme'],
        ['type' => 'heading', 'text' => '<script>alert(1)</script>Titolo', 'level' => 'h1', 'align' => 'center'],
        ['type' => 'text', 'html' => '<p onclick="x()">Testo <strong>ok</strong></p><script>alert(2)</script>'],
        ['type' => 'button', 'label' => 'Clic', 'url' => 'javascript:alert(3)', 'style' => 'primary', 'align' => 'left'],
        ['type' => 'image', 'src' => '/media/../config/app.php.png', 'alt' => 'x'],
        ['type' => 'evil', 'html' => '<script>alert(4)</script>'],
    ]]]],
    ['layout' => '1-1', 'columns' => [
        ['widgets' => [['type' => 'slider', 'autoplay' => 'yes', 'slides' => [['title' => 'Slide A', 'image' => '', 'text' => '', 'label' => '', 'url' => ''], ['title' => 'Slide B']]]]],
        ['widgets' => [
            ['type' => 'tabs', 'items' => [['title' => 'Uno', 'html' => '<p>Primo</p>'], ['title' => 'Due', 'html' => '<p>Secondo</p>']]],
            ['type' => 'accordion', 'items' => [['title' => 'Domanda?', 'html' => '<p>Risposta</p>']]],
            ['type' => 'posts', 'type_' => 'x', 'count' => 99],
        ]],
    ]],
];
req('POST', "/admin/pagine/$bid", ['_csrf' => $t("/admin/pagine/$bid"), 'title' => 'Pagina builder', 'slug' => 'pagina-builder', 'status' => 'published', 'mode' => 'builder',
    'body' => '<p>Testo classico conservato</p>', 'builder' => json_encode($evil)], $admin);
$bd = json_decode((string) DB::value('SELECT data FROM gf_pages WHERE id = ?', [$bid]), true);
check('Builder salvato: modalità e struttura validata', ($bd['mode'] ?? '') === 'builder' && count($bd['builder'] ?? []) === 2 && $bd['builder'][0]['layout'] === '1'
    && $bd['builder'][0]['bg_image'] === '' && count($bd['builder'][0]['columns'][0]['widgets']) === 5 && $bd['builder'][0]['columns'][0]['widgets'][0]['height'] === 'm', json_encode($bd['builder'][0] ?? null));
check('Builder: componente sconosciuto, javascript: e percorsi fuori da /media scartati', $bd['builder'][0]['columns'][0]['widgets'][3]['url'] === '' && $bd['builder'][0]['columns'][0]['widgets'][4]['src'] === ''
    && $bd['builder'][1]['columns'][1]['widgets'][2]['count'] === 12);
[$c, $ph, , $phd] = req('GET', '/pagina-builder/');
$main = preg_match('#<div class="builder-page">(.*)</div>\s*</main>#s', $ph, $mm) ? $mm[1] : $ph;
check('Pagina builder pubblicata con sezioni e componenti', $c === 200 && str_contains($ph, 'class="b-section') && str_contains($ph, 'b-hero') && str_contains($ph, 'Benvenuti nel builder')
    && str_contains($ph, 'data-slider') && str_contains($ph, 'data-tabs') && str_contains($ph, '<details>') && str_contains($ph, 'Riga 1<br>'));
check('Pagina builder: CSS e JS del builder caricati, h1 presente', str_contains($ph, '/assets/css/builder.css') && str_contains($ph, '/assets/js/builder-site.js') && str_contains($ph, '<h1 class="sr-only">Pagina builder</h1>'));
check('Pagina builder: niente script, gestori o javascript:, titolo escapato', !str_contains($main, '<script') && !str_contains($main, 'onclick') && !str_contains($main, 'javascript:')
    && str_contains($main, '&lt;script&gt;alert(1)&lt;/script&gt;Titolo') && str_contains($main, '<strong>ok</strong>'));
check('Pagina builder: nessuno stile inline (CSP)', !preg_match('/\sstyle=/i', $main) && str_contains($phd, "style-src 'self'"));
check('Altre pagine senza CSS del builder', !str_contains(req('GET', '/contatti/')[1], 'builder.css'));
req('POST', "/admin/pagine/$bid", ['_csrf' => $t("/admin/pagine/$bid"), 'title' => 'Pagina builder', 'slug' => 'pagina-builder', 'status' => 'published', 'mode' => 'classic',
    'body' => '<p>Testo classico conservato</p>', 'builder' => json_encode($bd['builder'])], $admin);
$ph = req('GET', '/pagina-builder/')[1];
$bd2 = json_decode((string) DB::value('SELECT data FROM gf_pages WHERE id = ?', [$bid]), true);
check('Ritorno all’editor classico: testo mostrato, sezioni conservate', str_contains($ph, 'Testo classico conservato') && !str_contains($ph, 'b-section') && ($bd2['builder'] ?? null) === $bd['builder']);
// Anteprima live: rende le sezioni inviate, ripulisce l'HTML pericoloso, non salva nulla, richiede il CSRF.
$pvJson = json_encode([['layout' => '1', 'columns' => [['widgets' => [
    ['type' => 'heading', 'text' => 'Anteprima live', 'level' => 'h2', 'align' => 'left'],
    ['type' => 'text', 'html' => '<script>alert(1)</script><p onclick="x">Testo di prova</p>'],
]]]]]);
[$pc, $pv] = req('POST', "/admin/pagine/$bid/anteprima-builder", ['_csrf' => $t("/admin/pagine/$bid"), 'builder' => $pvJson], $admin);
check('Anteprima builder: rende le sezioni inviate', $pc === 200 && str_contains($pv, 'class="b-section') && str_contains($pv, 'Anteprima live') && str_contains($pv, 'Testo di prova'));
check('Anteprima builder: niente script né gestori nel risultato', !str_contains($pv, '<script') && !str_contains($pv, 'onclick'));
$bd3 = json_decode((string) DB::value('SELECT data FROM gf_pages WHERE id = ?', [$bid]), true);
check('Anteprima builder: non salva le sezioni', ($bd3['builder'] ?? null) === $bd['builder']);
check('Anteprima builder: rifiutata senza CSRF', req('POST', "/admin/pagine/$bid/anteprima-builder", ['builder' => $pvJson], $admin)[0] === 400);
check('Pagina con dati strutturati: niente campi del builder nel form',!str_contains(req('GET', "/admin/pagine/$contactId", [], $admin)[1], 'data-builder'));

// --- 0.3.0: negozio, catalogo (area «shop» attivata dopo l'installazione) ----------------------------
if ($edition !== 'shop') {
    check('Negozio spento: /negozio/ non pubblico', req('GET', '/negozio/')[0] === 404);
    [$c] = req('POST', '/admin/moduli', ['_csrf' => $t('/admin/moduli'), 'area' => 'shop'], $admin);
}
check('Area Negozio attiva: tabelle create, voce di menu presente', ($edition === 'shop' || ($c === 303 && in_array('shop', $areasNow(), true))) && DB::value("SHOW TABLES LIKE 'gf_products'")
    && str_contains((string) DB::value("SELECT value FROM gf_settings WHERE name = 'menu'"), '/negozio/'));
check('Negozio vuoto pubblico', str_contains(req('GET', '/negozio/')[1], 'Nessun prodotto'));
req('POST', '/admin/prodotti/categorie', ['_csrf' => $t('/admin/prodotti/categorie'), 'name' => 'Abbigliamento'], $admin);
$catRoot = (int) DB::value("SELECT id FROM gf_product_categories WHERE slug = 'abbigliamento'");
req('POST', '/admin/prodotti/categorie', ['_csrf' => csrf(req('GET', '/admin/prodotti/categorie', [], $editor)[1]), 'name' => 'Magliette', 'parent_id' => $catRoot], $editor);
$catChild = (int) DB::value("SELECT id FROM gf_product_categories WHERE slug = 'magliette'");
req('POST', "/admin/prodotti/categorie/$catRoot", ['_csrf' => $t("/admin/prodotti/categorie/$catRoot"), 'name' => 'Abbigliamento', 'slug' => 'abbigliamento', 'parent_id' => $catChild], $admin);
check('Categorie: sottocategoria creata dall’editor, niente cicli', $catChild > 0 && (int) DB::value('SELECT parent_id FROM gf_product_categories WHERE id = ?', [$catChild]) === $catRoot
    && DB::value('SELECT parent_id FROM gf_product_categories WHERE id = ?', [$catRoot]) === null);
$newProduct = function (string $name, array $f) use ($t, $admin): int {
    [, , $loc] = req('POST', '/admin/prodotti', ['_csrf' => $t('/admin/prodotti'), 'name' => $name], $admin);
    $id = (int) basename($loc);
    req('POST', "/admin/prodotti/$id", ['_csrf' => $t("/admin/prodotti/$id"), 'name' => $name, 'status' => 'published'] + $f, $admin);
    return $id;
};
$tee = $newProduct('Maglietta <b>Bio</b>', ['slug' => 'maglietta', 'price' => '20,00', 'sale_price' => '15,00', 'sku' => 'TS-1', 'excerpt' => 'Cotone biologico',
    'attributes' => "Taglia: S | M | L\nColore: Rosso | Blu", 'has_variants' => '1', 'categories' => [$catChild], 'featured' => '1']);
$vars = array_column(DB::all('SELECT combo, label FROM gf_product_variants WHERE product_id = ?', [$tee]), 'combo', 'label');
check('Varianti create da tutte le combinazioni', count($vars) === 6 && isset($vars['M / Blu']), json_encode(array_keys($vars)));
$vpost = [];
foreach ($vars as $label => $combo) {
    $vpost[$combo] = ['enabled' => $label === 'L / Blu' ? '' : '1', 'sku' => $label === 'S / Rosso' ? 'TS-1-SR' : '', 'price' => $label === 'M / Blu' ? '25,00' : '',
        'stock' => ['S / Rosso' => '2', 'M / Blu' => '0'][$label] ?? ''];
}
req('POST', "/admin/prodotti/$tee", ['_csrf' => $t("/admin/prodotti/$tee"), 'name' => 'Maglietta <b>Bio</b>', 'slug' => 'maglietta', 'status' => 'published', 'price' => '20,00',
    'sale_price' => '15,00', 'sku' => 'TS-1', 'excerpt' => 'Cotone biologico', 'attributes' => "Taglia: S | M | L\nColore: Rosso | Blu", 'has_variants' => '1',
    'categories' => [$catChild], 'featured' => '1', 'variants' => $vpost], $admin);
$tp = DB::one('SELECT * FROM gf_products WHERE id = ?', [$tee]);
check('Prodotto con varianti: prezzi minimo/massimo, saldo, disponibilità ricalcolati', (int) $tp['price_min'] === 1500 && (int) $tp['price_max'] === 2500 && $tp['on_sale'] && $tp['in_stock']
    && $tp['name'] === 'Maglietta Bio' && (int) DB::value('SELECT COUNT(*) FROM gf_product_variants WHERE product_id = ? AND enabled = 1', [$tee]) === 5, json_encode($tp));
$poster = $newProduct('Poster', ['price' => '10', 'manage_stock' => '1', 'stock' => '0', 'attributes' => 'Formato: A3', 'weight' => '300']);
$tmpFile = tempnam(sys_get_temp_dir(), 'ebk') . '.txt';
file_put_contents($tmpFile, 'contenuto del libro');
$ebook = $newProduct('Guida digitale', ['price' => '5,00', 'digital' => '1', 'download_limit' => '3', 'file' => new CURLFile($tmpFile, 'text/plain', 'guida.txt')]);
$eb = DB::one('SELECT file_path, file_name, digital FROM gf_products WHERE id = ?', [$ebook]);
check('Prodotto digitale: file fuori dalla cartella pubblica', $eb['digital'] && $eb['file_name'] === 'guida.txt' && preg_match('/^[a-f0-9]{32}\.txt$/', (string) $eb['file_path'])
    && is_file(STORAGE_PATH . '/shop-files/' . $eb['file_path']) && req('GET', '/media/' . $eb['file_path'])[0] === 404, json_encode($eb));
@unlink($tmpFile);
$draft = $newProduct('Bozza segreta', ['price' => '1']);
req('POST', "/admin/prodotti/$draft", ['_csrf' => $t("/admin/prodotti/$draft"), 'name' => 'Bozza segreta', 'status' => 'draft', 'price' => '1'], $admin);
req('POST', "/admin/prodotti/$poster", ['_csrf' => $t("/admin/prodotti/$poster"), 'name' => 'Poster', 'status' => 'published', 'price' => 'abc'], $admin);
req('POST', "/admin/prodotti/$ebook", ['_csrf' => $t("/admin/prodotti/$ebook"), 'name' => 'Guida digitale', 'status' => 'published', 'price' => '5,00', 'sale_price' => '6,00', 'sku' => 'TS-1-SR'], $admin);
check('Prezzo non valido, sconto ≥ prezzo, SKU duplicato: rifiutati', (int) DB::value('SELECT price FROM gf_products WHERE id = ?', [$poster]) === 1000
    && DB::value('SELECT sale_price FROM gf_products WHERE id = ?', [$ebook]) === null && DB::value('SELECT sku FROM gf_products WHERE id = ?', [$ebook]) === null);
[$c, $shopHtml, , $shopHead] = req('GET', '/negozio/');
check('Catalogo: prodotti pubblicati, bozza esclusa, nome escapato', $c === 200 && str_contains($shopHtml, '3 prodotti') && !str_contains($shopHtml, 'Bozza segreta')
    && str_contains($shopHtml, 'Maglietta Bio') && str_contains($shopHtml, 'da 15,00') && str_contains($shopHtml, '/assets/css/shop.css'));
check('Catalogo: filtri per categoria, prezzo, attributi', str_contains($shopHtml, '/negozio/categoria/magliette/') && str_contains($shopHtml, 'name="f[Taglia][]" value="M"') && str_contains($shopHtml, 'name="min"'));
check('Catalogo: nessuno stile inline (CSP)', !preg_match('/\sstyle=/i', $shopHtml) && str_contains($shopHead, "style-src 'self'"));
$names = fn (string $qs) => preg_match_all('#<h3><a href="/prodotto/([a-z0-9-]+)/">#', req('GET', '/negozio/' . $qs)[1], $m) ? $m[1] : [];
check('Filtro attributo (Taglia M)', $names('?f%5BTaglia%5D%5B%5D=M') === ['maglietta']);
check('Filtro valore inesistente ignorato', count($names('?f%5BTaglia%5D%5B%5D=XXL')) === 3);
check('Filtro prezzo 6–12 €', $names('?min=6&max=12') === ['poster']);
check('Filtro «solo disponibili»: poster esaurito escluso', !in_array('poster', $names('?disponibili=1'), true) && count($names('?disponibili=1')) === 2);
check('Ordinamento per prezzo crescente', $names('?ordina=price') === ['guida-digitale', 'poster', 'maglietta']);
check('Ricerca per nome', $names('?cerca=guida') === ['guida-digitale']);
check('Categoria con sottocategorie', req('GET', '/negozio/categoria/abbigliamento/')[0] === 200 && $names('categoria/abbigliamento/') === ['maglietta'] && req('GET', '/negozio/categoria/nessuna/')[0] === 404);
check('Viste: compatta (tabella) ed elenco', str_contains(req('GET', '/negozio/?vista=compact')[1], 'class="shop-table"') && str_contains(req('GET', '/negozio/?vista=list')[1], 'class="p-list"'));
req('POST', '/admin/negozio', ['_csrf' => $t('/admin/negozio'), 'shop_view' => 'list', 'shop_per_page' => '4', 'shop_currency' => 'eur', 'shop_prices_include_tax' => '1', 'shop_country' => 'IT'], $admin);
check('Vista predefinita dal pannello', str_contains(req('GET', '/negozio/')[1], 'class="p-list"') && DB::value("SELECT value FROM gf_settings WHERE name = 'shop_currency'") === 'EUR');
[$c, $pp] = req('GET', '/prodotto/maglietta/');
check('Scheda prodotto: varianti, disponibilità per variante, dati strutturati', $c === 200 && str_contains($pp, 'M / Blu') && !str_contains($pp, 'L / Blu')
    && str_contains($pp, 'Ultimi 2 pezzi') && str_contains($pp, 'Esaurito') && str_contains($pp, '"AggregateOffer"') && str_contains($pp, '"lowPrice":"15.00"') && str_contains($pp, 'Magliette'));
check('Scheda prodotto: nessuno stile inline, bozza non pubblica', !preg_match('/\sstyle=/i', $pp) && req('GET', '/prodotto/bozza-segreta/')[0] === 404);
check('Prodotto esaurito non ordinabile mostrato come tale', str_contains(req('GET', '/prodotto/poster/')[1], 'Esaurito'));
check('Sitemap con negozio e prodotti', str_contains(req('GET', '/sitemap.xml')[1], '/prodotto/maglietta/') && !str_contains(req('GET', '/sitemap.xml')[1], 'bozza-segreta'));
check('Editor: prodotti sì, impostazioni del negozio no', req('GET', '/admin/prodotti', [], $editor)[0] === 200 && req('GET', '/admin/negozio', [], $editor)[0] === 403);
$pf = req('GET', "/admin/prodotti/$tee", [], $admin)[1];
check('Form prodotto: varianti modificabili, upload file', str_contains($pf, 'name="variants[') && str_contains($pf, 'enctype="multipart/form-data"'));
check('Builder: componente «Prodotti» disponibile', str_contains(req('GET', "/admin/pagine/$bid", [], $admin)[1], '"products"'));
req('POST', "/admin/pagine/$bid", ['_csrf' => $t("/admin/pagine/$bid"), 'title' => 'Pagina builder', 'slug' => 'pagina-builder', 'status' => 'published', 'mode' => 'builder', 'body' => '',
    'builder' => json_encode([['layout' => '1', 'columns' => [['widgets' => [['type' => 'products', 'source' => 'category', 'category' => 'abbigliamento', 'count' => 4, 'layout' => 'grid']]]]]])], $admin);
$bp = req('GET', '/pagina-builder/')[1];
check('Builder: prodotti di una categoria nella pagina', str_contains($bp, 'class="p-card"') && str_contains($bp, '/prodotto/maglietta/') && !str_contains($bp, '/prodotto/poster/') && str_contains($bp, 'shop.css'));
req('POST', "/admin/prodotti/$poster", ['_csrf' => $t("/admin/prodotti/$poster"), 'action' => 'delete'], $admin);
check('Prodotto eliminato', req('GET', '/prodotto/poster/')[0] === 404 && !DB::value('SELECT id FROM gf_products WHERE id = ?', [$poster]));

// --- 0.3.0: carrello, coupon, spedizioni, IVA, cassa ------------------------------------------------
$origin = ['Origin: ' . rtrim($base, '/')];
$cj = (string) tempnam(sys_get_temp_dir(), 'eucart');
$add = fn (array $f, string $jar) => req('POST', '/carrello/aggiungi', $f, $jar, $origin);
$cpost = fn (string $path, array $f, string $jar) => req('POST', $path, ['_csrf' => csrf(req('GET', $path, [], $jar)[1])] + $f, $jar);
$pp = req('GET', '/prodotto/maglietta/')[1];
check('Scheda prodotto: modulo «Aggiungi al carrello» con varianti', str_contains($pp, 'action="/carrello/aggiungi"') && str_contains($pp, 'name="attr[Taglia]"') && str_contains($pp, 'data-variants'));
check('Aggiunta senza Origin dello stesso sito: rifiutata', req('POST', '/carrello/aggiungi', ['product' => $tee, 'attr' => ['Taglia' => 'S', 'Colore' => 'Rosso']], $cj)[0] === 400);
$add(['product' => $tee, 'attr' => ['Taglia' => 'S', 'Colore' => 'Rosso'], 'qty' => '5'], $cj);
check('Aggiunta oltre la disponibilità: rifiutata e indica i pezzi disponibili', str_contains(req('GET', '/carrello/', [], $cj)[1], 'Disponibili solo 2 pezzi'));
[$c, , $loc] = $add(['product' => $tee, 'attr' => ['Taglia' => 'S', 'Colore' => 'Rosso'], 'qty' => '2'], $cj);
$add(['product' => $tee, 'attr' => ['Taglia' => 'M', 'Colore' => 'Blu'], 'qty' => '1'], $cj);
$cart = req('GET', '/carrello/', [], $cj)[1];
check('Variante esaurita non aggiunta', str_contains($cart, 'Prodotto esaurito'));
$add(['product' => $ebook, 'qty' => '1'], $cj);
[$c, $cart, , $ch] = req('GET', '/carrello/', [], $cj);
check('Carrello: quantità limitata al magazzino, subtotale, mai in cache', $c === 200 && str_contains($cart, 'name="qty[' . $tee . ':') && str_contains($cart, 'value="2"')
    && str_contains($cart, 'Guida digitale') && str_contains($cart, '35,00') && !str_contains($ch, 'X-GF-Cache'));
req('POST', '/admin/coupon', ['_csrf' => $t('/admin/coupon'), 'code' => 'sconto10'], $admin);
$cid = (int) DB::value("SELECT id FROM gf_coupons WHERE code = 'SCONTO10'");
req('POST', "/admin/coupon/$cid", ['_csrf' => $t("/admin/coupon/$cid"), 'code' => 'SCONTO10', 'type' => 'percent', 'amount' => '10', 'per_email_limit' => '1', 'active' => '1'], $admin);
check('Editor: coupon e spedizioni vietati', req('GET', '/admin/coupon', [], $editor)[0] === 403 && req('GET', '/admin/negozio/spedizioni', [], $editor)[0] === 403);
$cpost('/carrello/', ['coupon' => 'NONESISTE'], $cj);
check('Coupon inesistente rifiutato', str_contains(req('GET', '/carrello/', [], $cj)[1], 'Codice sconto non valido'));
$cpost('/carrello/', ['coupon' => 'sconto10'], $cj);
$cart = req('GET', '/carrello/', [], $cj)[1];
check('Coupon applicato (10%)', str_contains($cart, 'Codice sconto applicato') && str_contains($cart, '−3,50'));
[$c, $co] = req('GET', '/cassa/', [], $cj);
check('Cassa: spedizione Italia, totale con sconto, IVA inclusa scorporata', $c === 200 && str_contains($co, 'Spedizione standard') && !str_contains($co, 'Spedizione gratuita')
    && str_contains($co, '38,40') && str_contains($co, '6,92') && str_contains($co, 'noindex'));
$co = $cpost('/cassa/', ['action' => 'update', 'country' => 'DE'], $cj)[1];
check('Cassa: zona «Resto del mondo» per la Germania', str_contains($co, 'Spedizione internazionale') && !str_contains($co, 'Spedizione standard'));
$buyer = ['email' => 'Cliente@Example.test', 'name' => 'Mario Rossi', 'address' => 'Via Verdi 2', 'city' => 'Torino', 'postcode' => '10100', 'province' => 'TO', 'country' => 'IT'];
$co = $cpost('/cassa/', ['action' => 'order'] + $buyer, $cj)[1];
check('Ordine senza accettare le condizioni: rifiutato', str_contains($co, 'accetta le condizioni') && !DB::value('SELECT COUNT(*) FROM gf_orders'));
check('Ordine senza metodi di pagamento attivi: rifiutato', str_contains($co, 'non ha ancora attivato i pagamenti'));
$payCfg = fn (array $f) => req('POST', '/admin/negozio/pagamenti', ['_csrf' => $t('/admin/negozio/pagamenti')] + $f, $admin);
$bankCfg = ['pay_bank' => '1', 'bank_holder' => 'Negozio Prova srl', 'bank_iban' => 'it60 x054 2811 1010 0000 0123 456'];
$payCfg(['bank_iban' => 'IT00'] + $bankCfg);
check('Pagamenti: IBAN non valido rifiutato', DB::value("SELECT value FROM gf_settings WHERE name = 'shop_pay_bank'") === null);
$payCfg($bankCfg);
[$c, , $loc] = $cpost('/cassa/', ['action' => 'order', 'terms' => '1'] + $buyer, $cj);
$order = DB::one('SELECT * FROM gf_orders ORDER BY id DESC LIMIT 1');
check('Ordine con bonifico: totali congelati, in sospeso, email minuscola', $c === 303 && $order && str_contains($loc, '/ordine/' . $order['token'] . '/') && (int) $order['total'] === 3840
    && (int) $order['discount'] === 350 && (int) $order['tax_total'] === 692 && (int) $order['shipping_total'] === 690 && $order['coupon_code'] === 'SCONTO10'
    && $order['status'] === 'on-hold' && $order['payment_method'] === 'bank' && $order['email'] === 'cliente@example.test' && preg_match('/^\d{4}-\d{5}$/', (string) $order['number']), json_encode($order));
check('Righe dell’ordine con variante, SKU e IVA', (int) DB::value('SELECT COUNT(*) FROM gf_order_items WHERE order_id = ?', [$order['id']]) === 2
    && DB::value("SELECT sku FROM gf_order_items WHERE order_id = ? AND variant_label = 'S / Rosso'", [$order['id']]) === 'TS-1-SR');
check('Bonifico: merce riservata (stock della variante scalato)', (int) $order['stock_reduced'] === 1
    && (int) DB::value("SELECT stock FROM gf_product_variants WHERE product_id = ? AND label = 'S / Rosso'", [$tee]) === 0);
check('Carrello svuotato dopo l’ordine', str_contains(req('GET', '/carrello/', [], $cj)[1], 'Il carrello è vuoto'));
[$c, $op] = req('GET', parse_url($loc, PHP_URL_PATH));
check('Pagina dell’ordine con il link privato', $c === 200 && str_contains($op, $order['number']) && str_contains($op, 'In sospeso') && str_contains($op, 'Mario Rossi') && str_contains($op, 'noindex')
    && str_contains($op, 'IT60 X054 2811 1010 0000 0123 456') && str_contains($op, 'Ordine ' . $order['number']) && !str_contains($op, '/paga/'));
check('Pagina dell’ordine: token sbagliato 404', req('GET', '/ordine/' . str_repeat('a', 64) . '/')[0] === 404 && req('GET', '/ordine/abc/')[0] === 404);
check('Registro: nessun dato personale dell’ordine', !DB::value("SELECT COUNT(*) FROM gf_audit_log WHERE action = 'order.create' AND (detail LIKE '%@%' OR detail LIKE '%Rossi%')"));
$cj2 = (string) tempnam(sys_get_temp_dir(), 'eucart');
$add(['product' => $ebook], $cj2);
$cpost('/carrello/', ['coupon' => 'SCONTO10'], $cj2);
$co = $cpost('/cassa/', ['action' => 'order', 'terms' => '1'] + $buyer, $cj2)[1];
check('Coupon già usato dalla stessa email: ordine fermato', str_contains($co, 'Hai già usato questo codice') && (int) DB::value('SELECT COUNT(*) FROM gf_orders') === 1);
req('POST', '/admin/negozio', ['_csrf' => $t('/admin/negozio'), 'shop_view' => 'grid', 'shop_per_page' => '12', 'shop_currency' => 'EUR', 'shop_country' => 'IT',
    'tax' => [['country' => '*', 'class' => 'standard', 'rate' => '22'], ['country' => '*', 'class' => 'reduced', 'rate' => '10'], ['country' => 'de', 'class' => 'standard', 'rate' => '19'], ['country' => 'XX', 'class' => 'standard', 'rate' => '5']]], $admin);
check('Aliquote salvate (codice paese normalizzato, paese sconosciuto scartato)', (int) DB::value("SELECT rate FROM gf_tax_rates WHERE country = 'DE' AND class = 'standard'") === 1900
    && !DB::value("SELECT COUNT(*) FROM gf_tax_rates WHERE country = 'XX'") && DB::value("SELECT value FROM gf_settings WHERE name = 'shop_prices_include_tax'") === '0');
$co = $cpost('/cassa/', ['action' => 'update', 'country' => 'DE'], $cj2)[1];
check('Prezzi IVA esclusa: IVA tedesca aggiunta, prodotto digitale senza spedizione', str_contains($co, '5,95') && str_contains($co, '0,95') && !str_contains($co, 'name="rate"'));
req('POST', '/admin/negozio', ['_csrf' => $t('/admin/negozio'), 'shop_view' => 'grid', 'shop_per_page' => '12', 'shop_currency' => 'EUR', 'shop_country' => 'IT', 'shop_prices_include_tax' => '1'], $admin);
req('POST', '/admin/negozio/spedizioni', ['_csrf' => $t('/admin/negozio/spedizioni'), 'action' => 'zone_save', 'zone_id' => '1', 'name' => 'Italia', 'countries' => 'it, sm, va',
    'new' => ['type' => 'pickup', 'name' => 'Ritiro in negozio', 'sort' => '5']], $admin);
$cj3 = (string) tempnam(sys_get_temp_dir(), 'eucart');
$add(['product' => $tee, 'attr' => ['Taglia' => 'M', 'Colore' => 'Rosso'], 'qty' => '4'], $cj3);
$co = req('GET', '/cassa/', [], $cj3)[1];
check('Spedizione gratuita sopra la soglia e ritiro in sede', str_contains($co, 'Spedizione gratuita') && str_contains($co, 'Ritiro in negozio') && str_contains($co, '60,00'));
@unlink($cj);
@unlink($cj2);

// --- 0.3.0 fase F: pagamenti con finti server Stripe e PayPal ----------------------------------------
// Il server del CMS va avviato con GF_STRIPE_API=http://127.0.0.1:8093 e GF_PAYPAL_API=http://127.0.0.1:8095.
$tmp = sys_get_temp_dir();
@unlink("$tmp/gf-stripe-mock-sessions.json");
@unlink("$tmp/gf-paypal-mock-orders.json");
$stripeProc = proc_open([$php, '-S', '127.0.0.1:8093', "$root/tests/stripe-mock.php"], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp);
$paypalProc = proc_open([$php, '-S', '127.0.0.1:8095', "$root/tests/paypal-mock.php"], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pp);
usleep(800000);
$whsec = 'whsec_' . str_repeat('b', 32);
$payCfg($bankCfg + ['pay_stripe' => '1', 'stripe_mode' => 'test', 'stripe_sk' => 'pk_test_' . str_repeat('a', 24)]);
check('Pagamenti: chiave Stripe non valida rifiutata', !DB::value("SELECT COUNT(*) FROM gf_settings WHERE name = 'stripe_sk_test' AND value <> ''"));
$payCfg($bankCfg + ['pay_stripe' => '1', 'stripe_mode' => 'test', 'stripe_sk' => 'sk_test_' . str_repeat('a', 24), 'stripe_whsec' => $whsec,
    'pay_paypal' => '1', 'paypal_mode' => 'sandbox', 'paypal_client' => str_repeat('C', 40), 'paypal_secret' => str_repeat('S', 40), 'paypal_webhook' => 'WH1234567890ABCD']);
$pg = req('GET', '/admin/negozio/pagamenti', [], $admin)[1];
check('Pagamenti: tre metodi configurati, segreti cifrati e non mostrati', substr_count($pg, '>configurato<') === 3 && !str_contains($pg, 'SSSSSSSS') && !str_contains($pg, $whsec)
    && !str_contains((string) DB::value("SELECT value FROM gf_settings WHERE name = 'stripe_shopwhsec_test'"), 'whsec_')
    && !str_contains((string) DB::value("SELECT value FROM gf_settings WHERE name = 'paypal_secret_sandbox'"), 'SSSS'));
check('Editor: pagamenti vietati', req('GET', '/admin/negozio/pagamenti', [], $editor)[0] === 403);
$co = req('GET', '/cassa/', [], $cj3)[1];
check('Cassa: bonifico, Stripe e PayPal', str_contains($co, 'name="payment" value="bank"') && str_contains($co, 'value="stripe"') && str_contains($co, 'value="paypal"'));
@unlink($cj3);
$last = fn () => DB::one('SELECT * FROM gf_orders ORDER BY id DESC LIMIT 1');
$buy = function (array $item, string $method, string $email) use ($add, $cpost, $buyer, $last): array {
    $j = (string) tempnam(sys_get_temp_dir(), 'eucart');
    $add($item, $j);
    [$c, , $loc] = $cpost('/cassa/', ['action' => 'order', 'terms' => '1', 'payment' => $method, 'email' => $email] + $buyer, $j);
    @unlink($j);
    return [$c, $loc, $last()];
};
$status = fn (array $o) => DB::value('SELECT status FROM gf_orders WHERE id = ?', [$o['id']]);
$mStock = fn () => (int) DB::value("SELECT stock FROM gf_product_variants WHERE product_id = ? AND label = 'M / Rosso'", [$tee]);
$sessions = fn () => json_decode((string) @file_get_contents(sys_get_temp_dir() . '/gf-stripe-mock-sessions.json'), true) ?: [];
DB::run("UPDATE gf_product_variants SET stock = 10 WHERE product_id = ? AND label = 'M / Rosso'", [$tee]);
[$c, $loc, $so] = $buy(['product' => $tee, 'attr' => ['Taglia' => 'M', 'Colore' => 'Rosso'], 'qty' => '4'], 'stripe', 'carta@example.test');
$sess = $sessions()[$so['payment_ref']] ?? [];
check('Stripe: 303 verso Checkout, sessione con importo e ordine', $c === 303 && str_starts_with($loc, 'https://checkout.stripe.com/') && $so['status'] === 'pending'
    && $so['payment_method'] === 'stripe' && (int) ($sess['amount_total'] ?? 0) === (int) $so['total'] && ($sess['client_reference_id'] ?? '') === (string) $so['id'], "$c $loc");
check('Stripe: ordine in attesa, stock già impegnato alla creazione', $so['stock_reduced'] && $mStock() === 6);
$ourl = '/ordine/' . $so['token'] . '/';
$op = req('GET', $ourl . '?pagamento=ok')[1];
check('Stripe: ritorno senza conferma, «Paga ora» disponibile', str_contains($op, 'Stiamo ricevendo la conferma') && str_contains($op, 'action="' . $ourl . 'paga/"'));
check('Paga ora: senza Origin dello stesso sito rifiutato', req('POST', $ourl . 'paga/')[0] === 400);
[$c, , $loc] = req('POST', $ourl . 'paga/', [], null, $origin);
$so2 = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$so['id']]);
check('Paga ora: nuova sessione Stripe', $c === 303 && str_starts_with($loc, 'https://checkout.stripe.com/') && $so2['payment_ref'] !== $so['payment_ref'] && str_starts_with((string) $so2['payment_ref'], 'cs_test_'));
$stripeHook = function (array $ev, ?string $secret = null) use ($whsec): array {
    $p = (string) json_encode($ev);
    $ts = time();
    return req('POST', '/negozio/webhook/stripe', $p, null, ['Content-Type: application/json', 'Stripe-Signature: t=' . $ts . ',v1=' . hash_hmac('sha256', "$ts.$p", $secret ?? $whsec)]);
};
$sessEv = fn (string $id, string $type, array $o) => ['id' => $id, 'type' => $type, 'data' => ['object' => $o + ['object' => 'checkout.session']]];
$stripeHook($sessEv('evt_scaduta', 'checkout.session.expired', ['id' => $so['payment_ref'], 'client_reference_id' => (string) $so['id']]));
check('Webhook Stripe: sessione superata scaduta, ordine ancora in attesa', $status($so) === 'pending');
$paidEv = $sessEv('evt_pagato', 'checkout.session.completed', ['id' => $so2['payment_ref'], 'client_reference_id' => (string) $so['id'], 'payment_status' => 'paid',
    'amount_total' => (int) $so['total'], 'currency' => 'eur', 'payment_intent' => 'pi_test_123']);
check('Webhook Stripe: firma sbagliata o assente 400', $stripeHook($paidEv, 'whsec_' . str_repeat('x', 32))[0] === 400
    && req('POST', '/negozio/webhook/stripe', (string) json_encode($paidEv), null, ['Content-Type: application/json'])[0] === 400 && $status($so) === 'pending');
[$c] = $stripeHook($paidEv);
$so3 = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$so['id']]);
check('Webhook Stripe: pagato → in lavorazione, stock scalato', $c === 200 && $so3['status'] === 'processing' && $so3['paid_at'] && $so3['payment_ref'] === 'pi_test_123' && $mStock() === 6, json_encode($so3));
[$c] = $stripeHook($paidEv);
check('Webhook Stripe: evento ripetuto ignorato (stock scalato una volta)', $c === 200 && $mStock() === 6);

// --- impegno dello stock alla creazione dell'ordine (concorrenza) ---------------------------------
$stockBefore = $mStock();
$vid = (int) DB::value("SELECT id FROM gf_product_variants WHERE product_id = ? AND label = 'M / Rosso'", [$tee]);
$setStock = fn (int $n) => DB::run('UPDATE gf_product_variants SET stock = ? WHERE id = ?', [$n, $vid]);
$cartOf = fn (int $q) => [['p' => $tee, 'v' => $vid, 'q' => $q]];
$who = ['email' => 'race@example.test', 'phone' => '', 'billing' => ['name' => 'Prova'], 'shipping' => null, 'notes' => '', 'customer_id' => null, 'payment' => 'bank'];
$setStock(3);
$t1 = GF\Modules\Cart::totals($cartOf(2));
$setStock(1); // nel frattempo un altro cliente compra quasi tutto
$n0 = (int) DB::value('SELECT COUNT(*) FROM gf_orders');
check('Concorrenza: ultimo pezzo già venduto, ordine non creato e stock invariato', GF\Modules\Orders::create($t1, $who) === null
    && (int) DB::value('SELECT COUNT(*) FROM gf_orders') === $n0 && $mStock() === 1);
$setStock(3);
$o2 = GF\Modules\Orders::create(GF\Modules\Cart::totals($cartOf(2)), $who);
check('Ordine con disponibilità: pezzi impegnati subito alla creazione', is_array($o2) && (int) $o2['stock_reduced'] === 1 && $mStock() === 1);
GF\Modules\Orders::setStatus((int) $o2['id'], 'cancelled');
check('Ordine annullato prima del pagamento: pezzi restituiti', $mStock() === 3);
$o3 = GF\Modules\Orders::create(GF\Modules\Cart::totals($cartOf(1)), $who);
GF\Modules\Orders::setStatus((int) $o3['id'], 'cancelled');
$setStock(0); // il pezzo viene venduto prima che il pagamento arrivi
GF\Modules\Orders::setStatus((int) $o3['id'], 'processing', ['cancelled']);
$o3b = DB::one('SELECT status, stock_reduced FROM gf_orders WHERE id = ?', [$o3['id']]);
check('Pagamento tardivo su stock esaurito: in sospeso, stock non sotto zero', $o3b['status'] === 'on-hold' && !(int) $o3b['stock_reduced'] && $mStock() === 0);
$setStock(2);
$o4 = GF\Modules\Orders::create(GF\Modules\Cart::totals($cartOf(1)), $who);
DB::run('UPDATE gf_orders SET created_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 7200), $o4['id']]);
GF\Modules\Orders::releaseStale();
check('Ordine mai avviato al pagamento e scaduto: stock restituito', DB::value('SELECT status FROM gf_orders WHERE id = ?', [$o4['id']]) === 'failed' && $mStock() === 2);
$setStock($stockBefore);
[, , $s4] = $buy(['product' => $ebook], 'stripe', 'sync@example.test');
$all = $sessions();
$all[$s4['payment_ref']]['payment_status'] = 'paid';
$all[$s4['payment_ref']]['amount_total'] = 1;
file_put_contents("$tmp/gf-stripe-mock-sessions.json", json_encode($all));
$op = req('GET', '/ordine/' . $s4['token'] . '/')[1];
check('Stripe: sessione letta al ritorno, importo diverso → in sospeso', $status($s4) === 'on-hold' && str_contains($op, 'In sospeso'));
[, , $s5] = $buy(['product' => $ebook], 'stripe', 'scaduto@example.test');
$stripeHook($sessEv('evt_scaduta2', 'checkout.session.expired', ['id' => $s5['payment_ref'], 'client_reference_id' => (string) $s5['id']]));
check('Webhook Stripe: sessione scaduta → ordine annullato', $status($s5) === 'cancelled');

$ppOrders = fn () => json_decode((string) @file_get_contents(sys_get_temp_dir() . '/gf-paypal-mock-orders.json'), true) ?: [];
[$c, $loc, $po] = $buy(['product' => $ebook], 'paypal', 'paypal@example.test');
$unit = $ppOrders()[$po['payment_ref']]['purchase_units'][0] ?? [];
check('PayPal: 303 verso PayPal, importo e ordine', $c === 303 && $loc === 'https://www.sandbox.paypal.com/checkoutnow?token=' . $po['payment_ref'] && $po['status'] === 'pending'
    && ($unit['amount']['value'] ?? '') === '5.00' && ($unit['amount']['currency_code'] ?? '') === 'EUR' && ($unit['custom_id'] ?? '') === (string) $po['id'], "$c $loc " . json_encode($unit));
req('GET', '/ordine/' . $po['token'] . '/paypal/?token=ALTRO&PayerID=X');
check('PayPal: ritorno con un altro token, nessuna cattura', $status($po) === 'pending');
[$c, , $loc] = req('GET', '/ordine/' . $po['token'] . '/paypal/?token=' . $po['payment_ref'] . '&PayerID=X');
$po2 = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$po['id']]);
check('PayPal: ritorno → pagamento catturato, ordine digitale completato', $c === 303 && str_contains($loc, '/ordine/' . $po['token'] . '/') && $po2['status'] === 'completed'
    && $po2['paid_at'] && str_starts_with((string) $po2['payment_ref'], 'CAP'), json_encode($po2));
[, , $pw] = $buy(['product' => $ebook], 'paypal', 'webhook@example.test');
$ppHook = fn (array $ev, string $sig) => req('POST', '/negozio/webhook/paypal', (string) json_encode($ev), null, ['Content-Type: application/json', 'PayPal-Transmission-Sig: ' . $sig,
    'PayPal-Transmission-Id: t1', 'PayPal-Transmission-Time: ' . gmdate('c'), 'PayPal-Auth-Algo: SHA256withRSA', 'PayPal-Cert-Url: https://api.paypal.com/v1/notifications/certs/x']);
$approved = ['id' => 'WH-1', 'event_type' => 'CHECKOUT.ORDER.APPROVED', 'resource' => ['id' => $pw['payment_ref'], 'purchase_units' => [['custom_id' => (string) $pw['id']]]]];
check('Webhook PayPal: firma non verificata 400', $ppHook($approved, 'falsa')[0] === 400 && $status($pw) === 'pending');
[$c] = $ppHook($approved, 'firma-valida');
check('Webhook PayPal: ordine approvato → catturato e completato', $c === 200 && $status($pw) === 'completed');
$ppHook(['id' => 'WH-2', 'event_type' => 'PAYMENT.CAPTURE.DENIED', 'resource' => ['id' => 'CAPX', 'custom_id' => (string) $pw['id']]], 'firma-valida');
check('Webhook PayPal: rifiuto tardivo non annulla un ordine pagato', $status($pw) === 'completed');
// --- 0.3.0 fase G: ordini nel pannello, tracking, email, download ----------------------------------
$mailLog = (string) tempnam(sys_get_temp_dir(), 'smtp');
$smtpProc = proc_open([$php, "$root/tests/smtp-mock.php", '2526', $mailLog], [], $pp);
usleep(500000);
DB::run("UPDATE gf_settings SET value = 'none' WHERE name = 'smtp_auth'"); // il finto server SMTP accetta anche senza autenticazione
$mailOut = function () use ($mailLog): array {
    $out = [];
    foreach (array_filter(explode("\n", (string) file_get_contents($mailLog))) as $l) {
        $m = json_decode($l, true);
        preg_match('/^Subject: (.+?)\r?\n(?![ \t])/ms', $m['data'], $s);
        preg_match('/Content-Transfer-Encoding: base64\r?\n\r?\n(.+)$/s', $m['data'], $b);
        $out[] = ['to' => $m['to'][0] ?? '', 'subject' => mb_decode_mimeheader(preg_replace('/\r?\n[ \t]/', ' ', $s[1] ?? '')),
            'text' => (string) base64_decode((string) preg_replace('/\s+/', '', $b[1] ?? ''))];
    }
    return $out;
};
$lastMail = fn (string $to) => array_values(array_reverse(array_filter($mailOut(), fn ($m) => $m['to'] === $to)))[0] ?? ['subject' => '', 'text' => ''];
$adm = fn (string $path, array $f) => req('POST', $path, ['_csrf' => $t($path)] + $f, $admin);

[$c, $h] = req('GET', '/admin/ordini', [], $admin);
check('Pannello: elenco ordini con numeri e filtri per stato', $c === 200 && str_contains($h, (string) $order['number']) && str_contains($h, (string) $po['number']) && str_contains($h, 'In sospeso ('));
check('Pannello: filtro e ricerca', !str_contains(req('GET', '/admin/ordini?stato=completed', [], $admin)[1], (string) $order['number'])
    && str_contains(req('GET', '/admin/ordini?q=CLIENTE%40example', [], $admin)[1], (string) $order['number']));
check('Editor: ordini vietati', req('GET', '/admin/ordini', [], $editor)[0] === 403 && req('GET', '/admin/ordini/' . $order['id'], [], $editor)[0] === 403);
[$c, $h] = req('GET', '/admin/ordini/' . $order['id'], [], $admin);
check('Scheda ordine: righe, indirizzo e «Segna come pagato»', $c === 200 && str_contains($h, 'TS-1-SR') && str_contains($h, 'Via Verdi 2') && str_contains($h, 'value="paid"'));

$adm('/admin/negozio/email', ['mail' => ['processing' => ['on' => '1', 'subject' => 'Pagato! {numero}', 'body' => "Grazie {nome}\r\na presto"], 'cancelled' => []]
    + array_map(fn () => ['on' => '1'], \GF\Modules\OrderMail::TEMPLATES)]);
check('Modelli email: oggetto personalizzato, invio disattivabile', DB::value("SELECT value FROM gf_settings WHERE name = 'shop_mail_processing_subject'") === 'Pagato! {numero}'
    && DB::value("SELECT value FROM gf_settings WHERE name = 'shop_mail_cancelled_off'") === '1' && (string) DB::value("SELECT value FROM gf_settings WHERE name = 'shop_mail_completed_subject'") === '');
$adm('/admin/ordini/' . $order['id'], ['action' => 'paid']);
$o = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$order['id']]);
$m = $lastMail('cliente@example.test');
check('Bonifico confermato: in lavorazione, email al cliente con il modello', $o['status'] === 'processing' && $o['paid_at'] && $m['subject'] === 'Pagato! ' . $order['number']
    && str_contains($m['text'], 'Grazie Mario Rossi') && str_contains($m['text'], 'Maglietta Bio') && str_contains($m['text'], '/ordine/' . $order['token'] . '/'), json_encode($m));
$adm('/admin/ordini/' . $order['id'], ['action' => 'ship', 'carrier' => 'BRT', 'number' => '']);
check('Spedizione senza numero: rifiutata', DB::value('SELECT status FROM gf_orders WHERE id = ?', [$order['id']]) === 'processing');
$adm('/admin/ordini/' . $order['id'], ['action' => 'ship', 'carrier' => 'BRT', 'number' => '0123 456789']);
$o = DB::one('SELECT * FROM gf_orders WHERE id = ?', [$order['id']]);
$m = $lastMail('cliente@example.test');
check('Spedito: tracking BRT con link automatico, email con il tracking', $o['status'] === 'shipped' && $o['tracking_number'] === '0123 456789' && $o['shipped_at']
    && str_starts_with((string) $o['tracking_url'], 'https://vas.brt.it/') && str_contains($m['subject'], 'spedito') && str_contains($m['text'], '0123 456789') && str_contains($m['text'], $o['tracking_url']), json_encode($m));
$op = req('GET', '/ordine/' . $order['token'] . '/')[1];
check('Pagina dell’ordine: stato spedito e link di tracciamento', str_contains($op, 'Spedito') && str_contains($op, 'Segui la spedizione') && str_contains($op, '0123 456789'));
$adm('/admin/ordini/' . $order['id'], ['action' => 'ship', 'carrier' => 'Corriere locale', 'number' => 'X1', 'url' => 'javascript:alert(1)']);
check('Link di tracciamento non http: rifiutato', DB::value('SELECT tracking_number FROM gf_orders WHERE id = ?', [$order['id']]) === '0123 456789');

$n = count($mailOut());
$adm('/admin/ordini/' . $so['id'], ['action' => 'status', 'status' => 'cancelled']);
check('Annullato dal pannello: stock restituito, email disattivata non inviata', DB::value('SELECT status FROM gf_orders WHERE id = ?', [$so['id']]) === 'cancelled'
    && $mStock() === 10 && count($mailOut()) === $n);
check('Registro: cambi di stato con il solo numero d’ordine', (bool) DB::value("SELECT COUNT(*) FROM gf_audit_log WHERE action = 'order.status' AND detail LIKE ?", [$so['number'] . '%'])
    && !DB::value("SELECT COUNT(*) FROM gf_audit_log WHERE action LIKE 'order.%' AND detail LIKE '%@%'"));

[, , $nb] = $buy(['product' => $ebook], 'bank', 'nuovo@example.test');
$m = $lastMail('nuovo@example.test');
$ma = array_values(array_filter($mailOut(), fn ($x) => $x['to'] === 'negozio@example.test' && str_contains($x['subject'], (string) $nb['number'])))[0] ?? [];
check('Nuovo ordine con bonifico: email al cliente con IBAN e causale', $nb['status'] === 'on-hold' && str_contains($m['subject'], 'ricevuto') && str_contains($m['text'], 'IT60X0542811101000000123456')
    && str_contains($m['text'], 'Causale: Ordine ' . $nb['number']), json_encode($m));
check('Nuovo ordine: avviso al negozio con link al pannello', $ma && str_contains($ma['text'], '/admin/ordini/' . $nb['id']), json_encode($ma));

$dl = DB::one('SELECT * FROM gf_order_downloads WHERE order_id = ?', [$po['id']]);
check('Download creato al pagamento del prodotto digitale (limite del prodotto)', $dl && (int) $dl['max_downloads'] === 3 && $dl['expires_at'] && $dl['file_name'] === 'guida.txt', json_encode($dl));
check('Nessun download per ordini non pagati', !DB::value('SELECT COUNT(*) FROM gf_order_downloads WHERE order_id IN (?, ?)', [$nb['id'], $s5['id']]));
$op = req('GET', '/ordine/' . $po['token'] . '/')[1];
check('Pagina dell’ordine: link di download', str_contains($op, '/download/' . $dl['token'] . '/') && str_contains($op, '3 download rimasti'));
[$c, $body, , $hd] = req('GET', '/download/' . $dl['token'] . '/');
check('Download: file allegato, non in cache', $c === 200 && $body === 'contenuto del libro' && str_contains($hd, 'attachment; filename="guida.txt"') && stripos($hd, 'no-store') !== false
    && (int) DB::value('SELECT downloads FROM gf_order_downloads WHERE id = ?', [$dl['id']]) === 1);
req('GET', '/download/' . $dl['token'] . '/');
req('GET', '/download/' . $dl['token'] . '/');
[$c, $body] = req('GET', '/download/' . $dl['token'] . '/');
check('Download: oltre il limite 410', $c === 410 && str_contains($body, 'numero massimo') && (int) DB::value('SELECT downloads FROM gf_order_downloads WHERE id = ?', [$dl['id']]) === 3);
DB::run('UPDATE gf_order_downloads SET downloads = 0, expires_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 60), $dl['id']]);
check('Download: link scaduto 410', req('GET', '/download/' . $dl['token'] . '/')[0] === 410);
DB::run('UPDATE gf_order_downloads SET expires_at = NULL WHERE id = ?', [$dl['id']]);
$adm('/admin/ordini/' . $po['id'], ['action' => 'status', 'status' => 'refunded']);
check('Download: ordine rimborsato non scaricabile; token falso 404', req('GET', '/download/' . $dl['token'] . '/')[0] === 410 && req('GET', '/download/' . str_repeat('0', 64) . '/')[0] === 404);
[, , $de] = $buy(['product' => $ebook], 'stripe', 'digitale@example.test');
$stripeHook($sessEv('evt_dl', 'checkout.session.completed', ['id' => $de['payment_ref'], 'client_reference_id' => (string) $de['id'], 'payment_status' => 'paid',
    'amount_total' => (int) $de['total'], 'currency' => 'eur', 'payment_intent' => 'pi_test_dl']));
$tok = (string) DB::value('SELECT token FROM gf_order_downloads WHERE order_id = ?', [$de['id']]);
$m = $lastMail('digitale@example.test');
check('Prodotto digitale pagato: completato, email con il link di download', $tok !== '' && $status($de) === 'completed' && str_contains($m['subject'], 'completato')
    && str_contains($m['text'], '/download/' . $tok . '/'), json_encode($m));
// --- 0.3.0 fase H: account dei clienti ---------------------------------------------------------------
foreach (['127.0.0.1', '::1'] as $ip) { // limite di 10 ordini l'ora per indirizzo: questa run ne ha già fatti diversi
    (new \GF\Core\RateLimiter(10, 3600))->clear("order|$ip");
}
$sid = fn (string $jar) => preg_match('/\teu_sid\t(\S+)/', (string) file_get_contents($jar), $mm) ? $mm[1] : '';
$flashOf = fn (string $jar) => preg_match('/class="shop-notice is-\w+" role="status">([^<]+)</', req('GET', '/account/', [], $jar)[1], $mm) ? html_entity_decode($mm[1]) : '';
[, , $guest] = $buy(['product' => $ebook], 'bank', 'anna@example.test');
$aj = (string) tempnam(sys_get_temp_dir(), 'eucli');
[$c, $h] = req('GET', '/account/', [], $aj);
check('Area cliente: accesso e registrazione, noindex', $c === 200 && str_contains($h, 'value="login"') && str_contains($h, 'value="register"') && str_contains($h, 'noindex'));
$cpost('/account/', ['action' => 'register', 'name' => 'Anna Bianchi', 'email' => 'anna@example.test', 'password' => 'corta', 'privacy' => '1'], $aj);
check('Registrazione con password corta: rifiutata', !DB::value('SELECT COUNT(*) FROM gf_customers') && str_contains($flashOf($aj), 'almeno 10'));
$cpost('/account/', ['action' => 'register', 'name' => 'Anna Bianchi', 'email' => 'Anna@Example.test', 'password' => 'una-password-lunga', 'privacy' => '1'], $aj);
$cu = DB::one("SELECT * FROM gf_customers WHERE email = 'anna@example.test'");
$m = $lastMail('anna@example.test');
preg_match('#/account/conferma/([a-f0-9]{64})/#', $m['text'], $vt);
check('Registrazione: account da confermare, password con hash, token solo come hash', $cu && !$cu['verified_at'] && password_verify('una-password-lunga', $cu['password_hash'])
    && !empty($vt[1]) && $cu['token_hash'] === hash('sha256', $vt[1]) && !str_contains(json_encode($cu), $vt[1]), json_encode($m));
$cpost('/account/', ['action' => 'login', 'email' => 'anna@example.test', 'password' => 'una-password-lunga'], $aj);
check('Accesso prima della conferma: rifiutato', str_contains($flashOf($aj), 'Conferma prima'));
$before = $sid($aj);
[$c] = req('GET', '/account/conferma/' . $vt[1] . '/', [], $aj);
$h = req('GET', '/account/', [], $aj)[1];
check('Conferma: account attivo, accesso con nuova sessione, token consumato', $c === 303 && DB::value('SELECT verified_at FROM gf_customers WHERE id = ?', [$cu['id']])
    && DB::value('SELECT token_hash FROM gf_customers WHERE id = ?', [$cu['id']]) === null && str_contains($h, 'I miei ordini') && $sid($aj) !== $before);
$other = (string) tempnam(sys_get_temp_dir(), 'eucli');
req('GET', '/account/conferma/' . $vt[1] . '/', [], $other);
check('Link di conferma riusato: rifiutato', str_contains($flashOf($other), 'non valido o scaduto') && !str_contains(req('GET', '/account/', [], $other)[1], 'I miei ordini'));
check('Storico: anche l’ordine fatto come ospite con la stessa email', str_contains($h, (string) $guest['number']));
check('Sessione cliente: nessun accesso al pannello', req('GET', '/admin', [], $aj)[0] === 303);

$cpost('/account/dati/', ['name' => 'Anna Bianchi', 'phone' => '333 1234567', 'b_name' => 'Anna Bianchi', 'b_address' => 'Via Roma 1', 'b_city' => 'Milano', 'b_postcode' => '20100',
    'b_province' => 'MI', 'b_country' => 'IT', 's_country' => 'IT'], $aj);
$add(['product' => $tee, 'attr' => ['Taglia' => 'M', 'Colore' => 'Rosso'], 'qty' => '1'], $aj);
$co = req('GET', '/cassa/', [], $aj)[1];
check('Cassa da cliente connesso: dati e indirizzo salvati già compilati', str_contains($co, 'Connesso come anna@example.test') && str_contains($co, 'value="Via Roma 1"')
    && str_contains($co, 'value="anna@example.test"') && !str_contains($co, 'name="ship_different" value="1" data-recalc data-toggle="ship-to" checked'));
$cpost('/cassa/', ['action' => 'order', 'terms' => '1', 'payment' => 'bank', 'email' => 'anna@example.test', 'name' => 'Anna Bianchi', 'address' => 'Via Roma 1',
    'city' => 'Milano', 'postcode' => '20100', 'country' => 'IT'], $aj);
$ao = $last();
check('Ordine da cliente connesso: collegato all’account', (int) $ao['customer_id'] === (int) $cu['id'] && $ao['email'] === 'anna@example.test');

$n = count($mailOut());
$x = (string) tempnam(sys_get_temp_dir(), 'eucli');
$cpost('/account/', ['action' => 'register', 'name' => 'Intruso', 'email' => 'anna@example.test', 'password' => 'altra-password-lunga', 'privacy' => '1'], $x);
check('Registrazione con email già usata: stessa risposta, nessun nuovo account, avviso al titolare', str_contains($flashOf($x), 'Ti abbiamo inviato')
    && (int) DB::value("SELECT COUNT(*) FROM gf_customers WHERE email = 'anna@example.test'") === 1 && password_verify('una-password-lunga', (string) DB::value('SELECT password_hash FROM gf_customers WHERE id = ?', [$cu['id']]))
    && str_contains($lastMail('anna@example.test')['subject'], 'Hai già un account') && count($mailOut()) === $n + 1);
$cpost('/account/', ['action' => 'login', 'email' => 'anna@example.test', 'password' => 'sbagliata-davvero'], $x);
$wrong = $flashOf($x);
$cpost('/account/', ['action' => 'login', 'email' => 'nessuno@example.test', 'password' => 'sbagliata-davvero'], $x);
check('Accesso errato: stesso messaggio per email sconosciuta e password sbagliata', $wrong === 'Email o password non corretti.' && $flashOf($x) === $wrong);
for ($i = 0; $i < 5; $i++) {
    $cpost('/account/', ['action' => 'login', 'email' => 'nessuno@example.test', 'password' => 'x'], $x);
}
check('Accesso: limite di tentativi per indirizzo', str_contains($flashOf($x), 'Troppi tentativi'));

$cpost('/account/password/', ['email' => 'anna@example.test'], $x);
preg_match('#/account/password/([a-f0-9]{64})/#', $lastMail('anna@example.test')['text'], $rt);
$cpost('/account/password/', ['email' => 'nessuno@example.test'], $x);
check('Password dimenticata: link via email, nessuna differenza per indirizzi sconosciuti', !empty($rt[1]) && str_contains($flashOf($x), 'Se l’indirizzo è registrato'));
$cpost('/account/password/' . ($rt[1] ?? '') . '/', ['password' => 'nuova-password-lunga', 'password2' => 'diversa-password-lunga'], $x);
check('Nuova password: conferma diversa rifiutata', password_verify('una-password-lunga', (string) DB::value('SELECT password_hash FROM gf_customers WHERE id = ?', [$cu['id']])));
$cpost('/account/password/' . ($rt[1] ?? '') . '/', ['password' => 'nuova-password-lunga', 'password2' => 'nuova-password-lunga'], $x);
check('Nuova password salvata, accesso eseguito', password_verify('nuova-password-lunga', (string) DB::value('SELECT password_hash FROM gf_customers WHERE id = ?', [$cu['id']]))
    && str_contains(req('GET', '/account/', [], $x)[1], 'I miei ordini'));
$y = (string) tempnam(sys_get_temp_dir(), 'eucli');
$cpost('/account/password/' . ($rt[1] ?? '') . '/', ['password' => 'terza-password-lunga', 'password2' => 'terza-password-lunga'], $y);
check('Link per la password riusato: rifiutato', password_verify('nuova-password-lunga', (string) DB::value('SELECT password_hash FROM gf_customers WHERE id = ?', [$cu['id']])));

$cpost('/account/', ['action' => 'logout'], $aj);
check('Uscita: area cliente di nuovo chiusa', !str_contains(req('GET', '/account/', [], $aj)[1], 'I miei ordini'));
$cpost('/account/', ['action' => 'delete', 'password' => 'sbagliata-davvero'], $x);
check('Eliminazione con password errata: rifiutata', (bool) DB::value('SELECT id FROM gf_customers WHERE id = ?', [$cu['id']]));
$cpost('/account/', ['action' => 'delete', 'password' => 'nuova-password-lunga'], $x);
check('Account eliminato: ordini conservati e scollegati', !DB::value('SELECT id FROM gf_customers WHERE id = ?', [$cu['id']])
    && DB::value('SELECT customer_id FROM gf_orders WHERE id = ?', [$ao['id']]) === null && DB::value('SELECT id FROM gf_orders WHERE id = ?', [$ao['id']]));
foreach ([$aj, $other, $x, $y] as $j) {
    @unlink($j);
}
defined('PUBLIC_PATH') || define('PUBLIC_PATH', "$root/sites/eucms/.dev/public"); // come il router di sviluppo
$zipFile = \GF\Update\Backup::export(true, 'e2e');
$z = new ZipArchive();
$z->open($zipFile);
check('Backup: tabelle del negozio e file digitali inclusi', $z->locateName('shop-files/' . $eb['file_path']) !== false && str_contains((string) $z->getFromName('data.json'), '"gf_order_downloads"'));
$z->close();
$ordersBefore = (int) DB::value('SELECT COUNT(*) FROM gf_orders');
unlink(STORAGE_PATH . '/shop-files/' . $eb['file_path']);
[$err] = \GF\Update\Backup::restore($zipFile);
check('Ripristino: ordini e file digitale tornano', $err === null && (int) DB::value('SELECT COUNT(*) FROM gf_orders') === $ordersBefore
    && file_get_contents(STORAGE_PATH . '/shop-files/' . $eb['file_path']) === 'contenuto del libro', (string) $err);
@unlink($zipFile);
proc_terminate($smtpProc);
@unlink($mailLog);
proc_terminate($stripeProc);
proc_terminate($paypalProc);

echo "\n" . ($fails ? "$fails controlli NON superati\n" : "Tutti i controlli superati\n");
exit($fails ? 1 : 0);
