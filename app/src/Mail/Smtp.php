<?php
declare(strict_types=1);

namespace GF\Mail;

/**
 * Client SMTP minimale (RFC 5321): SSL implicito (465) o STARTTLS (587), AUTH PLAIN/LOGIN o XOAUTH2.
 * Certificati sempre verificati. Senza cifratura l'autenticazione è ammessa solo verso il loopback.
 */
final class Smtp
{
    /** @var resource|null */
    private $s = null;
    private array $ext = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $secure, // ssl | tls | none
        private string $helo = 'localhost',
        private int $timeout = 20,
    ) {
    }

    /**
     * @param array{type: string, user?: string, pass?: string, token?: string}|null $auth type: password | xoauth2
     * @param list<string> $to
     */
    public function send(string $from, array $to, string $message, ?array $auth): void
    {
        try {
            $this->connect();
            if ($auth !== null) {
                $this->auth($auth);
            }
            $this->cmd('MAIL FROM:<' . $from . '>', [250]);
            foreach ($to as $rcpt) {
                $this->cmd('RCPT TO:<' . $rcpt . '>', [250, 251]);
            }
            $this->cmd('DATA', [354]);
            // Righe che iniziano con un punto: raddoppiato (dot-stuffing).
            $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $message));
            $this->cmd(str_replace("\n", "\r\n", rtrim((string) $body, "\n")) . "\r\n.", [250]);
            $this->cmd('QUIT', [221], false);
        } finally {
            if (is_resource($this->s)) {
                fclose($this->s);
            }
            $this->s = null;
        }
    }

    private function connect(): void
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host, 'SNI_enabled' => true]]);
        $target = ($this->secure === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $s = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$s) {
            throw new MailException("Connessione a {$this->host}:{$this->port} non riuscita: " . ($errstr ?: "errore $errno"));
        }
        stream_set_timeout($s, $this->timeout);
        $this->s = $s;
        $this->expect([220]);
        $this->ehlo();
        if ($this->secure === 'tls') {
            if (!isset($this->ext['STARTTLS'])) {
                throw new MailException('Il server non offre STARTTLS.');
            }
            $this->cmd('STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($this->s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new MailException('Negoziazione TLS non riuscita (certificato non valido?).');
            }
            $this->ehlo();
        }
    }

    private function ehlo(): void
    {
        $lines = $this->cmd('EHLO ' . $this->helo, [250]);
        $this->ext = [];
        foreach (array_slice($lines, 1) as $l) {
            $parts = explode(' ', strtoupper(trim(substr($l, 4))), 2);
            $this->ext[$parts[0]] = $parts[1] ?? '';
        }
    }

    private function auth(array $auth): void
    {
        if ($this->secure === 'none' && !in_array($this->host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new MailException('Autenticazione rifiutata: la connessione non è cifrata (usa SSL o STARTTLS).');
        }
        $methods = explode(' ', $this->ext['AUTH'] ?? '');
        if ($auth['type'] === 'xoauth2') {
            $raw = base64_encode('user=' . $auth['user'] . "\x01auth=Bearer " . $auth['token'] . "\x01\x01");
            [$code] = $this->raw('AUTH XOAUTH2 ' . $raw);
            if ($code === 334) { // errore in JSON: va chiuso con una riga vuota
                $this->raw('');
                throw new MailException('Accesso OAuth rifiutato dal server: ricollega l’account.');
            }
            if ($code !== 235) {
                throw new MailException('Accesso OAuth rifiutato dal server (codice ' . $code . ').');
            }
            return;
        }
        if (in_array('PLAIN', $methods, true)) {
            $this->cmd('AUTH PLAIN ' . base64_encode("\0" . $auth['user'] . "\0" . $auth['pass']), [235], true, 'Nome utente o password non accettati');
            return;
        }
        $this->cmd('AUTH LOGIN', [334]);
        $this->cmd(base64_encode((string) $auth['user']), [334], true, 'Nome utente non accettato');
        $this->cmd(base64_encode((string) $auth['pass']), [235], true, 'Nome utente o password non accettati');
    }

    /** @return list<string> */
    private function cmd(string $line, array $ok, bool $strict = true, ?string $error = null): array
    {
        [$code, $lines] = $this->raw($line);
        if ($strict && !in_array($code, $ok, true)) {
            // Mai ripetere nel messaggio i comandi AUTH o i dati del messaggio.
            $shown = $error ?? 'Risposta inattesa del server' . (preg_match('/^(MAIL|RCPT|EHLO|STARTTLS|DATA)\b/', $line) ? ' a ' . strtok($line, ' :') : '');
            throw new MailException($shown . ' (' . $code . ' ' . trim(substr($lines[0] ?? '', 4)) . ')');
        }
        return $lines;
    }

    /** @return array{0: int, 1: list<string>} */
    private function raw(string $line): array
    {
        fwrite($this->s, $line . "\r\n");
        return $this->read();
    }

    private function expect(array $ok): void
    {
        [$code, $lines] = $this->read();
        if (!in_array($code, $ok, true)) {
            throw new MailException('Il server ha rifiutato la connessione (' . $code . ' ' . trim(substr($lines[0] ?? '', 4)) . ')');
        }
    }

    /** @return array{0: int, 1: list<string>} */
    private function read(): array
    {
        $lines = [];
        while (($l = fgets($this->s, 4096)) !== false) {
            $lines[] = rtrim($l, "\r\n");
            if (strlen($l) < 4 || $l[3] !== '-') {
                break;
            }
        }
        if (!$lines) {
            throw new MailException('Il server ha chiuso la connessione o non risponde.');
        }
        return [(int) substr($lines[count($lines) - 1], 0, 3), $lines];
    }
}
