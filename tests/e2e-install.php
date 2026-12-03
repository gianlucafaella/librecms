<?php
declare(strict_types=1);

/**
 * Test end-to-end dell'installer contro un server in esecuzione (installazione pulita).
 * Uso: php tests/e2e-install.php http://localhost:8080 <token> <db-host> <db-port> <db-name> <db-user> <db-pass> [file-credenziali-out]
 * L'ultimo argomento (opzionale) salva segreto TOTP e codici di recupero per i test successivi (es. tests/e2e-package.php).
 */
require dirname(__DIR__) . '/app/src/Core/Totp.php';

use GF\Core\Totp;

[$_, $base, $token, $dbHost, $dbPort, $dbName, $dbUser, $dbPass, $credOut] = $argv + array_fill(0, 9, '');
$jar = tempnam(sys_get_temp_dir(), 'gfjar');
$fails = 0;

function req(string $method, string $url, array $post = []): array
{
    global $jar;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HEADER => false, CURLOPT_FOLLOWLOCATION => false]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $body = (string) curl_exec($ch);
    $info = curl_getinfo($ch);
    return [$info['http_code'], $body, $info['redirect_url'] ?? ''];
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

echo "Installer end-to-end\n";
[$c, , $loc] = req('GET', "$base/");
check('Sito non installato reindirizza a /install/', $c === 302 && str_ends_with($loc, '/install/'));

[$c, $h] = req('GET', "$base/install/");
check('Passo 1 raggiungibile', $c === 200 && (str_contains($h, 'Token di installazione') || str_contains($h, 'Codice di installazione')));
check('Passo 2 bloccato senza token', req('GET', "$base/install/2")[0] === 302);

[$c, $h] = req('POST', "$base/install/", ['_csrf' => csrf($h), 'token' => 'sbagliato']);
check('Token errato rifiutato', (str_contains($h, 'Token di installazione non valido') || str_contains($h, 'Codice non valido')));
[$c, $h] = req('POST', "$base/install/", ['_csrf' => 'x', 'token' => $token]);
check('CSRF non valido rifiutato', str_contains($h, 'richiesta non valida'));

[, $h] = req('GET', "$base/install/");
[$c, , $loc] = req('POST', "$base/install/", ['_csrf' => csrf($h), 'token' => $token]);
check('Token corretto accettato', $c === 302 && str_ends_with($loc, '/install/2'));

[$c, $h] = req('GET', "$base/install/2");
check('Controlli compatibilità mostrati', str_contains($h, 'PDO MySQL') && str_contains($h, 'Versione PHP'));
[$c, , $loc] = req('POST', "$base/install/2", ['_csrf' => csrf($h)]);
check('Compatibilità superata', str_ends_with($loc, '/install/3'), $loc);

[, $h] = req('GET', "$base/install/3");
[, $h2] = req('POST', "$base/install/3", ['_csrf' => csrf($h), 'host' => $dbHost, 'port' => $dbPort, 'name' => $dbName, 'user' => $dbUser, 'pass' => 'password-errata', 'test' => 1]);
check('Database con credenziali errate rifiutato', str_contains($h2, 'Connessione non riuscita'));
[$c, , $loc] = req('POST', "$base/install/3", ['_csrf' => csrf($h), 'host' => $dbHost, 'port' => $dbPort, 'name' => $dbName, 'user' => $dbUser, 'pass' => $dbPass, 'continue' => 1]);
check('Database verificato', str_ends_with($loc, '/install/4'), $loc);

[, $h] = req('GET', "$base/install/4");
[$c, $h2, $loc] = req('POST', "$base/install/4", ['_csrf' => csrf($h)]);
check('Migrazioni eseguite', str_ends_with($loc, '/install/5'), strip_tags(substr($h2, 0, 400)));

[, $h] = req('GET', "$base/install/5");
[$c, , $loc] = req('POST', "$base/install/5", ['_csrf' => csrf($h), 'url' => $base, 'name' => 'Mario Rossi', 'email' => 'admin@example.test', 'timezone' => 'Europe/Rome', 'edition' => getenv('GF_EDITION') ?: 'blog']);
check('Configurazione sito salvata', str_ends_with($loc, '/install/6'));

[, $h] = req('GET', "$base/install/6");
[, $h2] = req('POST', "$base/install/6", ['_csrf' => csrf($h), 'phase' => 'account', 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'debole', 'password2' => 'debole']);
check('Password debole rifiutata', str_contains($h2, 'almeno 12 caratteri'));
$pw = 'Prova-Sicura-2026!';
req('POST', "$base/install/6", ['_csrf' => csrf($h), 'phase' => 'account', 'name' => 'Admin', 'email' => 'admin@example.test', 'password' => $pw, 'password2' => $pw]);
[, $h] = req('GET', "$base/install/6");
preg_match('/class="secret">([A-Z2-7 ]+)</', $h, $m);
$secret = str_replace(' ', '', $m[1] ?? '');
check('Segreto TOTP mostrato', strlen($secret) === 32);
[, $h2] = req('POST', "$base/install/6", ['_csrf' => csrf($h), 'phase' => 'totp', 'code' => '000000']);
check('Codice TOTP errato rifiutato', str_contains($h2, 'Codice non valido'));
req('POST', "$base/install/6", ['_csrf' => csrf($h), 'phase' => 'totp', 'code' => Totp::code($secret, intdiv(time(), 30))]);
[, $h] = req('GET', "$base/install/6");
preg_match_all('/<li>([0-9A-F]{6}-[0-9A-F]{6})<\/li>/', $h, $codes);
check('10 codici di recupero generati', count($codes[1]) === 10);
if ($credOut !== '') {
    file_put_contents($credOut, json_encode(['email' => 'admin@example.test', 'password' => $pw, 'secret' => $secret, 'codes' => $codes[1]]));
}
check('Segreto non più mostrato', !str_contains($h, $secret));
[$c, , $loc] = req('POST', "$base/install/6", ['_csrf' => csrf($h), 'phase' => 'codes', 'saved' => 1]);
check('Codici confermati', str_ends_with($loc, '/install/7'));

[, $h] = req('GET', "$base/install/7");
check('Verifica finale senza errori bloccanti', !str_contains($h, 'Non superato'), strip_tags($h));
[$c, , $loc] = req('POST', "$base/install/7", ['_csrf' => csrf($h)]);
check('Verifica finale superata', str_ends_with($loc, '/install/8'));
[$c, $h] = req('GET', "$base/install/8");
check('Installazione completata', str_contains($h, 'bloccato definitivamente'));

check('Installer bloccato dopo il completamento', req('GET', "$base/install/")[0] === 404);
check('Riavvio passo 3 impossibile', req('GET', "$base/install/3")[0] === 404);
[$c, $h] = req('GET', "$base/");
check('Homepage online', $c === 200 && str_contains($h, 'Mario Rossi'));

@unlink($jar);
echo $fails ? "\n$fails test falliti\n" : "\nTutti i test superati\n";
exit($fails ? 1 : 0);
