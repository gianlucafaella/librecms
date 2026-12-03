<?php
declare(strict_types=1);

/**
 * Test di sicurezza end-to-end (negativi) contro il server locale: 2FA, sessioni, autorizzazioni, redirect, upload, header.
 * Crea utenti di prova con segreto TOTP noto e ripulisce alla fine. Solo ambienti locali o di staging.
 * Uso: php tests/e2e-security.php http://localhost:8080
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
use GF\Core\RateLimiter;
use GF\Core\Totp;
use GF\Services\ApiTokens;

Config::loadFile(CONFIG_PATH . '/config.php') || exit("CMS non installato\n");
$base = rtrim($argv[1] ?? 'http://localhost:8080', '/');
$fails = 0;

function jar(): string
{
    return (string) tempnam(sys_get_temp_dir(), 'gfsec');
}

function req(string $jar, string $method, string $path, array $post = [], array $headers = []): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers]);
    if ($method === 'POST') {
        $multipart = (bool) array_filter($post, fn ($v) => $v instanceof CURLFile);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $post : http_build_query($post));
    }
    $raw = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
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
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . ($ok || $extra === '' ? '' : " — $extra") . "\n";
    $fails += $ok ? 0 : 1;
}

/** Password + secondo fattore; restituisce il token CSRF della dashboard o null. */
function login(string $jar, string $email, string $pass, string $code): ?string
{
    [, $html] = req($jar, 'GET', '/admin/login');
    req($jar, 'POST', '/admin/login', ['_csrf' => csrf($html), 'email' => $email, 'password' => $pass]);
    [, $html] = req($jar, 'GET', '/admin/login/2fa');
    [$c, , $loc] = req($jar, 'POST', '/admin/login/2fa', ['_csrf' => csrf($html), 'code' => $code]);
    if ($c !== 303 || !str_starts_with($loc, '/admin')) {
        return null;
    }
    [, $html] = req($jar, 'GET', '/admin');
    return csrf($html);
}

function makeUser(string $role, bool $totp = true): array
{
    $email = "sec-$role-" . bin2hex(random_bytes(3)) . '@example.test';
    $pass = 'Sec-Password-Prova-' . bin2hex(random_bytes(3));
    $secret = Totp::generateSecret();
    $now = date('Y-m-d H:i:s');
    $id = DB::insert('gf_users', ['email' => $email, 'display_name' => 'SEC', 'password_hash' => Crypto::hashPassword($pass), 'role' => $role,
        'totp_secret_enc' => $totp ? Crypto::encrypt($secret) : null, 'totp_enabled' => $totp ? 1 : 0, 'created_at' => $now, 'updated_at' => $now]);
    return ['id' => $id, 'email' => $email, 'pass' => $pass, 'secret' => $secret, 'codes' => $totp ? Auth::newRecoveryCodes($id) : []];
}

$admin = makeUser('admin');
$editor = makeUser('editor');
$noTotp = makeUser('admin', false);
$mediaIds = [];

try {
    echo "Header e cookie\n";
    $j = jar();
    [, , , $h] = req($j, 'GET', '/');
    foreach (['Content-Security-Policy: default-src \'self\'', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff', 'Referrer-Policy:'] as $hd) {
        check("header $hd", stripos($h, $hd) !== false);
    }
    [, , , $h] = req($j, 'GET', '/admin/login');
    check('cookie di sessione HttpOnly + SameSite=Strict', (bool) preg_match('/Set-Cookie: gf_sid=[^\r\n]*HttpOnly[^\r\n]*SameSite=Strict/i', $h));

    echo "Redirect\n";
    [$c, , $loc] = req($j, 'GET', '/%5C2130706433');
    check('SEC-05: "/\\host" non produce un redirect verso un altro host', !preg_match('#^(/[/\\\\]|https?:)#', $loc), "$c $loc");
    [$c, , $loc] = req($j, 'GET', '/%5C%5Cevil');
    check('SEC-05: "/\\\\host" non produce un redirect verso un altro host', !preg_match('#^(/[/\\\\]|https?:)#', $loc), "$c $loc");

    echo "Login ed enumerazione utenti\n";
    [, $html] = req($j, 'GET', '/admin/login');
    $t = csrf($html);
    [, $a] = req($j, 'POST', '/admin/login', ['_csrf' => $t, 'email' => 'inesistente-' . bin2hex(random_bytes(3)) . '@example.test', 'password' => 'x']);
    [, $b] = req($j, 'POST', '/admin/login', ['_csrf' => $t, 'email' => $editor['email'], 'password' => 'sbagliata']);
    check('stesso messaggio per utente inesistente e password errata', str_contains($a, 'Email o password non corretti') && str_contains($b, 'Email o password non corretti'));
    (new RateLimiter(5, 900))->clear('login-ip|127.0.0.1');
    (new RateLimiter(5, 900))->clear('login-ip|::1');

    echo "Sessione parziale (solo password) senza privilegi\n";
    $p = jar();
    [, $html] = req($p, 'GET', '/admin/login');
    $tBefore = csrf($html);
    req($p, 'POST', '/admin/login', ['_csrf' => $tBefore, 'email' => $admin['email'], 'password' => $admin['pass']]);
    foreach (['/admin', '/admin/sistema', '/admin/utenti', '/admin/security', '/admin/sistema/backup/scarica?name=x.zip'] as $u) {
        [$c, , $loc] = req($p, 'GET', $u);
        check("GET $u prima della 2FA → login", in_array($c, [302, 303], true) && str_starts_with($loc, '/admin/login'), "$c $loc");
    }
    $before = count(glob(STORAGE_PATH . '/backups/*.zip') ?: []);
    [$c, , $loc] = req($p, 'POST', '/admin/sistema/backup', ['_csrf' => $tBefore]);
    check('POST backup prima della 2FA → login, nessun file creato', in_array($c, [302, 303], true) && count(glob(STORAGE_PATH . '/backups/*.zip') ?: []) === $before, "$c $loc");
    [$c] = req($p, 'GET', '/api/v1', [], ['Authorization: Bearer gfk_' . str_repeat('0', 64)]);
    check('API con token falso → 401', $c === 401);

    echo "2FA: blocco dei tentativi\n";
    [, $html] = req($p, 'GET', '/admin/login/2fa');
    $t = csrf($html);
    for ($i = 0; $i < 5; $i++) {
        req($p, 'POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => sprintf('%06d', random_int(0, 999999))]);
    }
    [$c, $html] = req($p, 'POST', '/admin/login/2fa', ['_csrf' => $t, 'code' => $admin['codes'][0]]);
    check('dopo 5 codici errati anche un codice valido è bloccato', $c === 200 && str_contains($html, 'Troppi tentativi'), (string) $c);
    (new RateLimiter(5, 900))->clear('login-2fa|' . $admin['id']);

    echo "Sessioni e CSRF\n";
    $a1 = jar();
    [, $html] = req($a1, 'GET', '/admin/login');
    $tPre = csrf($html);
    $t1 = login($a1, $admin['email'], $admin['pass'], $admin['codes'][1]);
    check('login amministratore (sessione A)', $t1 !== null && $t1 !== '');
    check('SEC-10: token CSRF rinnovato al login', $t1 !== null && $t1 !== $tPre);
    $a2 = jar();
    $t2 = login($a2, $admin['email'], $admin['pass'], $admin['codes'][2]);
    check('login amministratore (sessione B)', $t2 !== null && $t2 !== '');

    [, $html] = req($a1, 'GET', '/admin/reauth?next=' . rawurlencode('//evil.example/x'));
    [$c, , $loc] = req($a1, 'POST', '/admin/reauth?next=' . rawurlencode('//evil.example/x'), ['_csrf' => csrf($html), 'password' => $admin['pass'], 'code' => $admin['codes'][3]]);
    check('reauth: next esterno ignorato', $c === 303 && $loc === '/admin', "$c $loc");

    $newPass = 'Nuova-Password-Sicura-' . bin2hex(random_bytes(3));
    [$c, , $loc] = req($a1, 'POST', '/admin/security/password', ['_csrf' => $t1, 'current' => $admin['pass'], 'password' => $newPass, 'password2' => $newPass]);
    check('cambio password (sessione A)', $c === 303 && password_verify($newPass, (string) DB::value('SELECT password_hash FROM gf_users WHERE id = ?', [$admin['id']])), "$c $loc");
    [$c] = req($a1, 'GET', '/admin');
    check('la sessione che ha cambiato la password resta valida', $c === 200, (string) $c);
    [$c, , $loc] = req($a2, 'GET', '/admin');
    check('SEC-02: le altre sessioni sono invalidate dal cambio password', in_array($c, [302, 303], true) && str_starts_with($loc, '/admin/login'), "$c $loc");

    echo "Autorizzazioni (ruolo editor)\n";
    $e = jar();
    $te = login($e, $editor['email'], $editor['pass'], $editor['codes'][0]);
    check('login editor', $te !== null);
    foreach (['/admin/sistema', '/admin/utenti', '/admin/impostazioni', '/admin/redirect', '/admin/registro'] as $u) {
        [$c] = req($e, 'GET', $u);
        check("editor: GET $u → 403", $c === 403, (string) $c);
    }
    [$c] = req($e, 'POST', '/admin/sistema/backup', ['_csrf' => (string) $te]);
    check('editor: POST backup → 403', $c === 403, (string) $c);
    [$c] = req($e, 'POST', '/admin/utenti/' . $admin['id'], ['_csrf' => (string) $te, 'action' => 'role']);
    check('editor: cambio ruolo di altri → 403', $c === 403 && DB::value('SELECT role FROM gf_users WHERE id = ?', [$admin['id']]) === 'admin', (string) $c);

    echo "API e 2FA\n";
    $tok = ApiTokens::create($noTotp['id'], 'sec', ['content:write'], 30);
    [$c] = req(jar(), 'GET', '/api/v1', [], ["Authorization: Bearer $tok"]);
    check('token di un utente senza 2FA attiva → 401', $c === 401, (string) $c);

    echo "Upload\n";
    $dir = sys_get_temp_dir() . '/gfsec-' . bin2hex(random_bytes(3));
    mkdir($dir);
    file_put_contents("$dir/shell.php", "<?php echo 'pwned';");
    file_put_contents("$dir/poly.php.gif", "GIF89a\x01\x00\x01\x00\x80\x00\x00\xff\xff\xff\x00\x00\x00!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;<?php echo 'pwned'; ?>");
    $maxBefore = (int) DB::value('SELECT COALESCE(MAX(id), 0) FROM gf_media');
    [, $html] = req($a1, 'GET', '/admin/media');
    req($a1, 'POST', '/admin/media', ['_csrf' => csrf($html), 'files[0]' => new CURLFile("$dir/shell.php", 'image/jpeg', 'shell.php'), 'files[1]' => new CURLFile("$dir/poly.php.gif", 'image/gif', 'poly.php.gif')]);
    $rows = DB::all('SELECT id, path FROM gf_media WHERE id > ?', [$maxBefore]);
    $mediaIds = array_column($rows, 'id');
    check('file PHP con content-type falso rifiutato', !array_filter($rows, fn ($r) => str_contains($r['path'], 'shell')));
    check('poliglotta GIF/PHP salvato con nome casuale ed estensione dal tipo reale', count($rows) === 1 && (bool) preg_match('#^uploads/\d{4}/\d{2}/poly-php-[a-f0-9]{6}\.(gif|webp)$#', $rows[0]['path'] ?? ''), json_encode($rows));
    [$c] = req(jar(), 'GET', '/media/uploads/x.php');
    check('/media/*.php → 403', $c === 403, (string) $c);
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
} finally {
    foreach ($mediaIds as $mid) {
        $path = DB::value('SELECT path FROM gf_media WHERE id = ?', [$mid]);
        $path && @unlink(PUBLIC_PATH . '/media/' . $path);
        DB::run('DELETE FROM gf_media WHERE id = ?', [$mid]);
    }
    foreach ([$admin, $editor, $noTotp] as $u) {
        DB::run('DELETE FROM gf_api_tokens WHERE user_id = ?', [$u['id']]);
        DB::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$u['id']]);
        DB::run('UPDATE gf_audit_log SET user_id = NULL WHERE user_id = ?', [$u['id']]);
        DB::run('DELETE FROM gf_users WHERE id = ?', [$u['id']]);
        (new RateLimiter(5, 900))->clear('login-user|' . $u['email']);
        (new RateLimiter(5, 900))->clear('login-2fa|' . $u['id']);
        (new RateLimiter(5, 900))->clear('reauth|' . $u['id']);
    }
    (new RateLimiter(5, 900))->clear('login-ip|127.0.0.1');
    (new RateLimiter(5, 900))->clear('login-ip|::1');
}

echo "\n" . ($fails ? "$fails test FALLITI" : 'Tutti i test di sicurezza superati') . "\n";
exit($fails ? 1 : 0);
