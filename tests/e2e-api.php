<?php
declare(strict_types=1);

/**
 * Test end-to-end dell'API contenuti contro un server locale con CMS installato.
 * Crea utente e token di prova, esercita gli endpoint e ripristina lo stato iniziale.
 * Uso: php tests/e2e-api.php http://localhost:8080
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('PUBLIC_PATH', dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/app/bootstrap.php';

use GF\Core\Config;
use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Core\RateLimiter;
use GF\Core\Totp;
use GF\Services\ApiTokens;

Config::loadFile(CONFIG_PATH . '/config.php') || exit("CMS non installato\n");
$base = rtrim($argv[1] ?? 'http://localhost:8080', '/');
$fails = 0;

function api(string $method, string $path, ?string $token, mixed $json = null, ?array $multipart = null): array
{
    global $base;
    $ch = curl_init($base . $path);
    $headers = $token ? ['Authorization: Bearer ' . $token] : [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HEADER => true]);
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($json) ? $json : json_encode($json));
    } elseif ($multipart !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$info['http_code'], json_decode(substr($raw, $info['header_size']), true), substr($raw, 0, $info['header_size']), $info['redirect_url'] ?? ''];
}

function http(string $path): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false]);
    $body = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    return [$info['http_code'], $body, (string) parse_url($info['redirect_url'] ?? '', PHP_URL_PATH)];
}

function check(string $label, bool $ok, mixed $extra = ''): void
{
    global $fails;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : ' — ' . (is_string($extra) ? $extra : json_encode($extra, JSON_UNESCAPED_UNICODE))) . "\n";
    $fails += $ok ? 0 : 1;
}

foreach (['127.0.0.1', '::1'] as $ip) {
    (new RateLimiter(20, 900))->clear('api-fail|' . $ip);
}
$now = date('Y-m-d H:i:s');
$uid = DB::insert('gf_users', ['email' => 'api-' . bin2hex(random_bytes(4)) . '@example.test', 'display_name' => 'API E2E', 'password_hash' => Crypto::hashPassword(bin2hex(random_bytes(16))),
    'role' => 'editor', 'totp_secret_enc' => Crypto::encrypt(Totp::generateSecret()), 'totp_enabled' => 1, 'created_at' => $now, 'updated_at' => $now]);
$read = ApiTokens::create($uid, 'E2E lettura', [], 30);
$write = ApiTokens::create($uid, 'E2E scrittura', ['content:write', 'media:write'], 30);
$page = DB::one("SELECT * FROM gf_pages WHERE slug = 'home'");
$maxRev = (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM gf_revisions');
$created = [];
$mediaIds = [];

try {
    echo "Autenticazione\n";
    [$c, $j, $h] = api('GET', '/api/v1', null);
    check('senza token → 401 JSON', $c === 401 && ($j['error']['code'] ?? '') === 'unauthorized' && stripos($h, 'application/json') !== false);
    [$c] = api('GET', '/api/v1', 'gfk_' . str_repeat('0', 64));
    check('token inventato → 401', $c === 401);
    [$c, $j, $h] = api('GET', '/api/v1', $read);
    check('token valido → profilo e permessi', $c === 200 && $j['token']['scopes'] === ['content:read'] && stripos($h, 'no-store') !== false, $j);
    check('last_used_at aggiornato', (bool) DB::value('SELECT last_used_at FROM gf_api_tokens WHERE user_id = ? AND name = ?', [$uid, 'E2E lettura']));
    [$c, $j] = api('POST', '/api/v1/entries', $read, ['type' => 'post', 'title' => 'x']);
    check('token in sola lettura non scrive → 403', $c === 403 && $j['error']['code'] === 'insufficient_scope');
    [$c] = api('PUT', '/api/v1/entries', $write);
    check('metodo non ammesso → 405', $c === 405);
    [$c] = api('GET', '/api/v1/inesistente', $write);
    check('endpoint inesistente → 404', $c === 404);

    echo "Contenuti\n";
    [$c, $j] = api('GET', '/api/v1/entries?type=post&status=published&limit=2', $read);
    check('elenco articoli pubblicati (paginato, senza body)', $c === 200 && count($j['data']) <= 2 && $j['total'] >= 1 && !isset($j['data'][0]['body']), $j['total'] ?? $j);
    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'post', 'title' => 'X', 'colore' => 'rosso']);
    check('campo sconosciuto → 422 con elenco ammessi', $c === 422 && $j['error']['code'] === 'unknown_fields' && in_array('title', $j['error']['details']['allowed'], true));
    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'ricetta', 'title' => 'X']);
    check('tipo non valido → 422', $c === 422 && $j['error']['code'] === 'invalid_type');
    [$c, $j] = api('POST', '/api/v1/entries', $write, '{non json');
    check('JSON non valido → 400', $c === 400);
    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'post', 'title' => '']);
    check('titolo vuoto → 422 validation', $c === 422 && $j['error']['code'] === 'validation');

    $slug = 'api-e2e-' . bin2hex(random_bytes(3));
    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'post', 'title' => 'Articolo da API', 'slug' => $slug, 'body' => '<h2>Ciao</h2><p onclick="x()">testo <a href="javascript:alert(1)">link</a></p><script>x</script>', 'tags' => ['api', 'ia']]);
    $id = (int) ($j['id'] ?? 0);
    $created[] = $id;
    check('creazione bozza → 201', $c === 201 && $id > 0 && $j['status'] === 'draft' && $j['live'] === false, $j);
    check('HTML ripulito (script, onclick, javascript:)', isset($j['body']) && !preg_match('/script|onclick|javascript:/i', $j['body']) && str_contains($j['body'], '<h2>'), $j['body'] ?? '');
    check('tag salvati', ($j['tags'] ?? []) === ['api', 'ia'], $j['tags'] ?? null);
    check('preview_url fornito', str_ends_with($j['preview_url'] ?? '', "/admin/anteprima/post/$id"));
    [$c] = http("/blog/$slug/");
    check('bozza non visibile sul sito', $c === 404, (string) $c);

    [$c, $j] = api('PATCH', "/api/v1/entries/$id", $write, ['status' => 'published', 'seo_description' => 'Descrizione SEO']);
    check('PATCH parziale: pubblica, il resto invariato', $c === 200 && $j['live'] === true && $j['title'] === 'Articolo da API' && $j['tags'] === ['api', 'ia'], $j);
    [$c, $html] = http("/blog/$slug/");
    check('pubblicato visibile sul sito', $c === 200 && str_contains($html, 'Articolo da API'));
    [$c, $j] = api('PATCH', "/api/v1/entries/$id", $write, ['slug' => $slug . '-v2', 'title' => 'Articolo da API v2']);
    [$c2, , $loc] = http("/blog/$slug/");
    check('cambio slug → 301 dal vecchio URL', $c === 200 && $c2 === 301 && $loc === "/blog/$slug-v2/", "$c $c2 $loc");
    [$c, $j] = api('PATCH', "/api/v1/entries/$id", $write, ['published_at' => date('Y-m-d H:i:s', time() + 86400)]);
    check('data futura → programmato', $c === 200 && $j['live'] === false && $j['status'] === 'published');
    [$c] = http("/blog/$slug-v2/");
    check('programmato non visibile', $c === 404, (string) $c);

    [$c, $j] = api('GET', "/api/v1/entries/$id/revisions", $read);
    check('revisioni elencate', $c === 200 && count($j['data']) === 3, count($j['data'] ?? []));
    $first = end($j['data'])['id'] ?? 0;
    [$c, $j] = api('POST', "/api/v1/entries/$id/revisions/$first/restore", $write);
    check('ripristino revisione (slug invariato)', $c === 200 && $j['title'] === 'Articolo da API' && $j['slug'] === "$slug-v2" && $j['status'] === 'draft', $j);
    check('audit indica il token', (bool) DB::value("SELECT id FROM gf_audit_log WHERE user_id = ? AND detail LIKE '%(API: E2E scrittura)%'", [$uid]));

    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'portfolio', 'title' => 'Lavoro API', 'data' => ['client' => 'Cliente', 'year' => '2026', 'stack' => ['PHP', 'MariaDB'], 'url' => 'ftp://no']]);
    check('link progetto non http → 422', $c === 422);
    [$c, $j] = api('POST', '/api/v1/entries', $write, ['type' => 'portfolio', 'title' => 'Lavoro API', 'data' => ['client' => 'Cliente', 'year' => '2026', 'stack' => ['PHP', 'MariaDB']]]);
    $created[] = (int) ($j['id'] ?? 0);
    check('portfolio con dettagli progetto', $c === 201 && ($j['data']['stack'] ?? null) === ['PHP', 'MariaDB'], $j);

    echo "Pagine\n";
    [$c, $j] = api('GET', '/api/v1/pages', $read);
    check('elenco pagine', $c === 200 && count($j['data']) >= 8);
    [$c, $j] = api('GET', '/api/v1/pages/home', $read);
    check('pagina per slug con data strutturata', $c === 200 && is_array($j['data']) && $j['system'] === true);
    $keys = array_keys($j['data']);
    $strKey = null;
    foreach ($j['data'] as $k => $v) {
        if (is_string($v) && !str_starts_with(trim($v), '<')) {
            $strKey = $k;
            break;
        }
    }
    [$c, $j2] = api('PATCH', '/api/v1/pages/home', $write, ['data' => ['inventata' => 'x']]);
    check('chiave data inesistente → 422', $c === 422 && $j2['error']['code'] === 'unknown_fields');
    [$c, $j2] = api('PATCH', '/api/v1/pages/home', $write, ['slug' => 'altro', 'data' => [$strKey => 'Testo <b>da</b> API']]);
    $changed = array_diff_key((array) $j2['data'], [$strKey => 1]);
    $orig = array_diff_key(json_data($page['data']), [$strKey => 1]);
    check("PATCH data.$strKey: tag rimossi, altre chiavi invariate, slug di sistema bloccato", $c === 200 && $j2['data'][$strKey] === 'Testo da API' && $changed == $orig && $j2['slug'] === 'home', $j2['data'][$strKey] ?? $j2);
    [$c, $html] = http('/');
    check('modifica visibile sul sito (cache invalidata)', $c === 200 && str_contains($html, 'Testo da API'));

    echo "Media\n";
    $png = sys_get_temp_dir() . '/gf-api-' . bin2hex(random_bytes(3)) . '.png';
    $im = imagecreatetruecolor(300, 200);
    imagepng($im, $png);
    [$c] = api('POST', '/api/v1/media', $read, null, ['file' => new CURLFile($png, 'image/png', 'api.png')]);
    check('upload senza media:write → 403', $c === 403);
    [$c, $j] = api('POST', '/api/v1/media', $write, null, ['file' => new CURLFile($png, 'image/png', 'api.png'), 'alt' => 'Prova API']);
    $mediaIds[] = (int) ($j['id'] ?? 0);
    check('upload → 201 WebP con alt', $c === 201 && $j['mime'] === 'image/webp' && $j['alt'] === 'Prova API', $j);
    [$c, $j] = api('PATCH', '/api/v1/media/' . end($mediaIds), $write, ['alt' => 'Nuovo alt']);
    check('PATCH alt media', $c === 200 && $j['alt'] === 'Nuovo alt' && $j['title'] === '');
    [$c, $j] = api('PATCH', "/api/v1/entries/$id", $write, ['cover_media_id' => 999999]);
    check('copertina inesistente → 422', $c === 422);
    @unlink($png);

    echo "Eliminazione e revoca\n";
    api('PATCH', "/api/v1/entries/$id", $write, ['status' => 'published', 'published_at' => date('Y-m-d H:i:s', time() - 60)]);
    [$c] = api('DELETE', "/api/v1/entries/$id", $write);
    [$c2] = http("/blog/$slug-v2/");
    check('DELETE → contenuto rimosso, URL 410', $c === 200 && $c2 === 410, "$c $c2");
    DB::run("UPDATE gf_api_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = ? AND name = 'E2E lettura'", [$uid]);
    [$c] = api('GET', '/api/v1', $read);
    check('token scaduto → 401', $c === 401);
    DB::run("UPDATE gf_users SET status = 'disabled' WHERE id = ?", [$uid]);
    [$c] = api('GET', '/api/v1', $write);
    check('utente disattivato → token non valido', $c === 401);
    DB::run("UPDATE gf_users SET status = 'active' WHERE id = ?", [$uid]);
    $tid = (int) DB::value("SELECT id FROM gf_api_tokens WHERE user_id = ? AND name = 'E2E scrittura'", [$uid]);
    ApiTokens::revoke($uid, $tid);
    [$c] = api('GET', '/api/v1', $write);
    check('token revocato → 401', $c === 401);
    check('nel DB solo hash, mai il token in chiaro', !DB::value('SELECT id FROM gf_api_tokens WHERE token_hash = ? OR token_hash = ?', [$write, $read]));
} finally {
    foreach (array_filter($created) as $cid) {
        DB::run('DELETE FROM gf_entries WHERE id = ?', [$cid]);
    }
    foreach (array_filter($mediaIds) as $mid) {
        $path = DB::value('SELECT path FROM gf_media WHERE id = ?', [$mid]);
        $path && @unlink(PUBLIC_PATH . '/media/' . $path);
        DB::run('DELETE FROM gf_media WHERE id = ?', [$mid]);
    }
    DB::run('UPDATE gf_pages SET title = ?, slug = ?, data = ?, body = ?, seo_title = ?, seo_description = ?, updated_at = ? WHERE id = ?', [$page['title'], $page['slug'], $page['data'], $page['body'], $page['seo_title'], $page['seo_description'], $page['updated_at'], $page['id']]);
    DB::run('DELETE FROM gf_revisions WHERE id > ?', [$maxRev]);
    DB::run("DELETE FROM gf_redirects WHERE source LIKE '/blog/api-e2e-%'");
    DB::run("DELETE FROM gf_terms WHERE taxonomy = 'tag' AND slug IN ('api', 'ia') AND id NOT IN (SELECT term_id FROM gf_entry_terms)");
    DB::run('DELETE FROM gf_users WHERE id = ?', [$uid]);
    GF\Core\Cache::flush();
}

echo $fails ? "\n$fails test falliti\n" : "\nTutti i test superati\n";
exit($fails ? 1 : 0);
