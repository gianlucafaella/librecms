<?php
declare(strict_types=1);

/**
 * Finto server SMTP per i test (solo 127.0.0.1, senza cifratura).
 * Accetta AUTH PLAIN/LOGIN con mailer@example.test / segreta e AUTH XOAUTH2 con il token «tok-access».
 * Ogni messaggio ricevuto è una riga JSON in <file>: {auth, user, from, to, data}.
 *
 * Uso: php tests/smtp-mock.php <porta> <file>
 */
[$_, $port, $out] = $argv + [null, '2525', sys_get_temp_dir() . '/smtp-mock.jsonl'];
$srv = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr) ?: exit("$errstr\n");
while ($c = @stream_socket_accept($srv, -1)) {
    $w = function (string $l) use ($c): void {
        fwrite($c, $l . "\r\n");
    };
    $w('220 mock ESMTP');
    $m = ['auth' => null, 'user' => null, 'from' => null, 'to' => [], 'data' => ''];
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        $cmd = strtoupper(strtok($line, ' ') ?: '');
        if ($cmd === 'EHLO') {
            $w('250-mock');
            $w('250-AUTH PLAIN LOGIN XOAUTH2');
            $w('250 8BITMIME');
        } elseif ($cmd === 'AUTH') {
            $parts = explode(' ', $line);
            $type = strtoupper($parts[1] ?? '');
            if ($type === 'PLAIN') {
                [, $u, $p] = explode("\0", (string) base64_decode($parts[2] ?? '')) + [null, '', ''];
                $ok = $u === 'mailer@example.test' && $p === 'segreta';
            } elseif ($type === 'LOGIN') {
                $w('334 VXNlcm5hbWU6');
                $u = base64_decode(rtrim((string) fgets($c)));
                $w('334 UGFzc3dvcmQ6');
                $p = base64_decode(rtrim((string) fgets($c)));
                $ok = $u === 'mailer@example.test' && $p === 'segreta';
            } else {
                $raw = (string) base64_decode($parts[2] ?? '');
                $ok = (bool) preg_match("/^user=([^\x01]+)\x01auth=Bearer tok-access\x01\x01$/", $raw, $mm);
                $u = $mm[1] ?? '';
                if (!$ok) {
                    $w('334 ' . base64_encode('{"status":"401"}'));
                    fgets($c);
                }
            }
            $m['auth'] = $type;
            $m['user'] = $u;
            $w($ok ? '235 ok' : '535 auth failed');
        } elseif ($cmd === 'MAIL') {
            $m['from'] = trim(substr($line, 10), '<> ');
            $w('250 ok');
        } elseif ($cmd === 'RCPT') {
            $m['to'][] = trim(substr($line, 8), '<> ');
            $w('250 ok');
        } elseif ($cmd === 'DATA') {
            $w('354 go');
            while (($d = fgets($c)) !== false && rtrim($d, "\r\n") !== '.') {
                $m['data'] .= $d;
            }
            file_put_contents($out, json_encode($m) . "\n", FILE_APPEND | LOCK_EX);
            $w('250 queued');
        } elseif ($cmd === 'QUIT') {
            $w('221 bye');
            break;
        } else {
            $w('502 unknown');
        }
    }
    fclose($c);
}
