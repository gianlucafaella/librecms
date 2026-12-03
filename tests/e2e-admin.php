<?php
declare(strict_types=1);

/**
 * Test end-to-end dell'area riservata contro un server locale con CMS installato.
 * Crea un utente di prova con segreto TOTP noto, esercita login/2FA/CRUD/media e poi ripulisce.
 * Uso: php tests/e2e-admin.php http://localhost:8080
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Auth;
use GF\Core\Config;
use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Core\Totp;

Config::loadFile(CONFIG_PATH . '/config.php') || exit("CMS non installato\n");
$base = rtrim($argv[1] ?? 'http://localhost:8080', '/');
$jar = tempnam(sys_get_temp_dir(), 'gfadm');
$fails = 0;

function req(string $method, string $path, array|string $post = [], bool $multipart = false): array
{
    global $jar, $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : (is_string($post) ? $post : http_build_query($post)));
    }
    $raw = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    $headers = substr($raw, 0, $info['header_size']);
    return [$info['http_code'], substr($raw, $info['header_size']), $info['redirect_url'] ?? '', $headers];
}

function csrf(string $html): string
{
    preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}

function check(string $label, bool $ok, string $extra = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : " — $extra") . "\n";
    $fails += $ok ? 0 : 1;
}

function path(string $url): string
{
    return (string) parse_url($url, PHP_URL_PATH);
}

// --- Setup: utente di prova con 2FA già attiva ---
$email = 'e2e-' . bin2hex(random_bytes(4)) . '@example.test';
$pass = 'E2e-Password-Sicura-' . bin2hex(random_bytes(3));
$secret = Totp::generateSecret();
$now = date('Y-m-d H:i:s');
$uid = DB::insert('gf_users', ['email' => $email, 'display_name' => 'E2E', 'password_hash' => Crypto::hashPassword($pass), 'role' => 'admin',
    'totp_secret_enc' => Crypto::encrypt($secret), 'totp_enabled' => 1, 'created_at' => $now, 'updated_at' => $now]);
$codes = Auth::newRecoveryCodes($uid);
$created = [];

try {
    echo "Accesso\n";
    [$c, , $loc] = req('GET', '/admin');
    check('/admin senza sessione → login', in_array($c, [302, 303], true) && path($loc) === '/admin/login', "$c $loc");
    [$c, $html, , $h] = req('GET', '/admin/login');
    check('pagina di login 200 + no-store + noindex', $c === 200 && stripos($h, 'no-store') !== false && stripos($h, 'noindex') !== false);
    $t = csrf($html);
    [$c] = req('POST', '/admin/login', ['email' => $email, 'password' => $pass]);
    check('POST senza CSRF rifiutato', $c === 403 || $c === 400, (string) $c);
    [$c, $html] = req('POST', '/admin/login', ['_csrf' => $t, 'email' => $email, 'password' => 'sbagliata']);
    check('password errata → errore', $c === 200 && str_contains($html, 'non corretti'));
    [$c, , $loc] = req('POST', '/admin/login', ['_csrf' => $t, 'email' => $email, 'password' => $pass]);
    check('password corretta → 2FA', $c === 303 && path($loc) === '/admin/login/2fa', "$c $loc");
    [, $html] = req('GET', '/admin/login/2fa');
    $t = csrf($html);
    [$c] = req('GET', '/admin/contenuti/post');
    check('dopo la sola password l’area resta chiusa', $c === 302 || $c === 303, (string) $c);
    [$c, $html] = req('POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => '000000']);
    check('codice 2FA errato → errore', $c === 200 && str_contains($html, 'non valido'));
    $code = Totp::code($secret, intdiv(time(), 30));
    [$c, , $loc] = req('POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => $code]);
    check('codice TOTP corretto → dashboard', $c === 303 && path($loc) === '/admin', "$c $loc");
    [$c, $html] = req('GET', '/admin');
    check('dashboard 200', $c === 200 && str_contains($html, 'Stato del sistema'));
    $t = csrf($html);

    req('POST', '/admin/logout', ['_csrf' => $t]);
    [$c] = req('GET', '/admin');
    check('logout chiude la sessione', $c === 302 || $c === 303);
    [, $html] = req('GET', '/admin/login');
    req('POST', '/admin/login', ['_csrf' => csrf($html), 'email' => $email, 'password' => $pass]);
    [, $html] = req('GET', '/admin/login/2fa');
    $t = csrf($html);
    [$c, $html] = req('POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => $code]);
    check('stesso codice TOTP riusato → rifiutato (anti-replay)', $c === 200 && str_contains($html, 'non valido'));
    [$c, , $loc] = req('POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => $codes[0]]);
    check('codice di recupero → accesso', $c === 303 && path($loc) === '/admin', "$c $loc");
    check('codice di recupero consumato', Auth::remainingCodes($uid) === 9);

    echo "Contenuti\n";
    [$c, $html] = req('GET', '/admin/contenuti/post/nuovo');
    check('form nuovo articolo 200 con editor', $c === 200 && str_contains($html, 'data-editor'));
    $t = csrf($html);
    $slug = 'e2e-articolo-' . bin2hex(random_bytes(3));
    $form = ['_csrf' => $t, 'title' => 'Articolo E2E', 'slug' => $slug, 'excerpt' => 'Riassunto', 'body' => '<p>Ciao <strong>mondo</strong></p><script>alert(1)</script>',
        'status' => 'draft', 'published_at' => date('Y-m-d\TH:i', time() - 60), 'sort' => '0', 'tags' => 'e2e, prova', 'cover_media_id' => '0'];
    [$c, , $loc] = req('POST', '/admin/contenuti/post/nuovo', $form);
    preg_match('#/admin/contenuti/post/(\d+)$#', path($loc), $m);
    $id = (int) ($m[1] ?? 0);
    $created[] = $id;
    check('bozza creata', $c === 303 && $id > 0, "$c $loc");
    $row = DB::one('SELECT * FROM gf_entries WHERE id = ?', [$id]);
    check('HTML ripulito (niente <script>)', $row && !str_contains($row['body'], 'script') && str_contains($row['body'], '<strong>'));
    check('tag salvati', (int) DB::value('SELECT COUNT(*) FROM gf_entry_terms WHERE entry_id = ?', [$id]) === 2);
    [$c] = req('GET', "/blog/$slug/");
    check('bozza non visibile sul sito (404)', $c === 404, (string) $c);
    [$c, $html] = req('GET', "/admin/anteprima/post/$id");
    check('anteprima bozza 200 + noindex', $c === 200 && str_contains($html, 'Articolo E2E') && str_contains($html, 'noindex'));

    [$c, , $loc] = req('POST', "/admin/contenuti/post/$id", ['status' => 'published', 'title' => 'Articolo E2E pubblicato'] + $form);
    [$c] = req('GET', "/blog/$slug/");
    check('pubblicato → 200 sul sito', $c === 200, (string) $c);
    [$c] = req('GET', "/blog/$slug/");
    $newSlug = $slug . '-nuovo';
    req('POST', "/admin/contenuti/post/$id", ['status' => 'published', 'slug' => $newSlug, 'title' => 'Articolo E2E pubblicato'] + $form);
    [$c, , $loc] = req('GET', "/blog/$slug/");
    check('slug cambiato → 301 dal vecchio URL', $c === 301 && path($loc) === "/blog/$newSlug/", "$c $loc");
    [$c, $html] = req('GET', "/blog/$newSlug/");
    check('nuovo URL 200 (cache invalidata)', $c === 200 && str_contains($html, 'Articolo E2E pubblicato'));

    $revs = DB::all("SELECT id FROM gf_revisions WHERE entity = 'entry' AND entity_id = ? ORDER BY id", [$id]);
    check('revisioni salvate', count($revs) === 2, (string) count($revs));
    [, $html] = req('GET', "/admin/contenuti/post/$id");
    [$c] = req('POST', "/admin/contenuti/post/$id/ripristina", ['_csrf' => csrf($html), 'revision' => $revs[0]['id']]);
    $row = DB::one('SELECT title, slug, status FROM gf_entries WHERE id = ?', [$id]);
    check('revisione ripristinata (titolo vecchio, slug invariato)', $c === 303 && $row['title'] === 'Articolo E2E' && $row['slug'] === $newSlug, json_encode($row));
    check('tag conservati dopo il ripristino', (int) DB::value('SELECT COUNT(*) FROM gf_entry_terms WHERE entry_id = ?', [$id]) === 2);

    [, $html] = req('GET', "/admin/contenuti/post/$id");
    req('POST', "/admin/contenuti/post/$id", ['_csrf' => csrf($html), 'status' => 'published', 'slug' => $newSlug, 'published_at' => date('Y-m-d\TH:i', time() + 86400)] + $form);
    [$c] = req('GET', "/blog/$newSlug/");
    check('data futura → programmato, non visibile (404)', $c === 404, (string) $c);

    [, $html] = req('GET', "/admin/contenuti/post/$id");
    [$c] = req('POST', "/admin/contenuti/post/$id", ['_csrf' => csrf($html), 'title' => '', 'slug' => $newSlug] + $form);
    check('titolo vuoto → errore di validazione', $c === 200);

    echo "Media\n";
    $png = tempnam(sys_get_temp_dir(), 'gfpng') . '.png';
    $im = imagecreatetruecolor(2400, 1200);
    imagefill($im, 0, 0, imagecolorallocate($im, 214, 66, 56));
    imagepng($im, $png);
    [, $html] = req('GET', '/admin/media');
    $before = (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM gf_media');
    [$c, , $loc] = req('POST', '/admin/media', ['_csrf' => csrf($html), 'files[0]' => new CURLFile($png, 'image/png', 'prova e2e.png')], true);
    $m = DB::one('SELECT * FROM gf_media WHERE id > ? ORDER BY id DESC LIMIT 1', [$before]);
    check('upload PNG → WebP ridimensionato a 2000 px', $m && $m['mime'] === 'image/webp' && (int) $m['width'] === 2000, json_encode($m));
    $fake = tempnam(sys_get_temp_dir(), 'gffake') . '.jpg';
    file_put_contents($fake, '<?php echo 1;');
    [, $html] = req('GET', '/admin/media');
    req('POST', '/admin/media', ['_csrf' => csrf($html), 'files[0]' => new CURLFile($fake, 'image/jpeg', 'finto.jpg')], true);
    check('file non immagine travestito → rifiutato', (int) DB::value('SELECT COUNT(*) FROM gf_media WHERE path LIKE ?', ['%finto%']) === 0);
    if ($m) {
        [, $html] = req('GET', '/admin/media');
        req('POST', '/admin/media/' . $m['id'], ['_csrf' => csrf($html), 'alt' => 'Quadrato rosso', 'title' => '']);
        check('testo alternativo salvato', DB::value('SELECT alt FROM gf_media WHERE id = ?', [$m['id']]) === 'Quadrato rosso');
        req('POST', '/admin/media/' . $m['id'] . '/elimina', ['_csrf' => csrf($html)]);
        check('media eliminato (DB e file)', !DB::value('SELECT id FROM gf_media WHERE id = ?', [$m['id']]) && !is_file(PUBLIC_PATH . '/media/' . $m['path']));
    }
    @unlink($png);
    @unlink($fake);

    echo "Pagine, impostazioni, utenti\n";
    $pid = (int) DB::value("SELECT id FROM gf_pages WHERE slug = 'contatti'");
    [$c, $html] = req('GET', "/admin/pagine/$pid");
    check('form pagina strutturata 200', $c === 200 && str_contains($html, 'name="data['));
    [$c] = req('GET', "/admin/pagine/$pid/anteprima");
    check('anteprima pagina 200', $c === 200);
    [$c] = req('GET', '/admin/impostazioni');
    check('impostazioni 200', $c === 200);
    [$c, $html] = req('GET', '/admin/utenti');
    check('utenti 200 (ri-autenticazione recente)', $c === 200 && str_contains($html, $email));
    [$c] = req('GET', '/admin/registro');
    check('registro attività 200', $c === 200);

    echo "Eliminazione\n";
    DB::run('UPDATE gf_entries SET published_at = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$id]);
    [, $html] = req('GET', "/admin/contenuti/post/$id");
    [$c] = req('POST', "/admin/contenuti/post/$id/elimina", ['_csrf' => csrf($html)]);
    [$c2] = req('GET', "/blog/$newSlug/");
    check('contenuto pubblicato eliminato → 410', $c === 303 && $c2 === 410, "$c $c2");
    $created = [];
} finally {
    foreach ($created as $cid) {
        DB::run('DELETE FROM gf_entries WHERE id = ?', [$cid]);
    }
    DB::run("DELETE FROM gf_redirects WHERE source LIKE '/blog/e2e-articolo-%'");
    DB::run("DELETE FROM gf_terms WHERE taxonomy = 'tag' AND slug IN ('e2e', 'prova') AND id NOT IN (SELECT term_id FROM gf_entry_terms)");
    DB::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$uid]);
    DB::run('DELETE FROM gf_users WHERE id = ?', [$uid]);
    @unlink($jar);
}

echo $fails ? "\n$fails test falliti\n" : "\nTutti i test superati\n";
exit($fails ? 1 : 0);
