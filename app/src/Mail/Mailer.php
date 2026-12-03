<?php
declare(strict_types=1);

namespace GF\Mail;

use GF\Repositories\Settings;

/**
 * Invio email del sito (notifiche ordini, conferme account, prove dal pannello).
 * Trasporti: SMTP (password, Microsoft 365 o Gmail via OAuth) oppure mail() di PHP.
 * Non registra destinatari né contenuti: chi chiama decide cosa annotare nel registro.
 */
final class Mailer
{
    public const SECURE = ['ssl' => 'SSL/TLS (porta 465)', 'tls' => 'STARTTLS (porta 587)', 'none' => 'Nessuna (solo server locale)'];
    public const AUTH = ['password' => 'Nome utente e password', 'microsoft' => 'Microsoft 365 (OAuth)', 'google' => 'Gmail (OAuth)', 'none' => 'Nessuna'];

    public static function configured(): bool
    {
        return in_array(Settings::get('mail_transport'), ['smtp', 'mail'], true) && filter_var(Settings::get('mail_from'), FILTER_VALIDATE_EMAIL);
    }

    /** @throws MailException */
    public static function send(string $to, string $subject, string $text, ?string $html = null, ?string $replyTo = null): void
    {
        if (!self::configured()) {
            throw new MailException('Email non configurata: completa Impostazioni → Email.');
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || ($replyTo !== null && !filter_var($replyTo, FILTER_VALIDATE_EMAIL))) {
            throw new MailException('Indirizzo email non valido.');
        }
        $from = Settings::get('mail_from');
        $message = self::build($from, Settings::get('mail_from_name') ?: Settings::get('site_name'), $to, $subject, $text, $html, $replyTo);

        if (Settings::get('mail_transport') === 'mail') {
            [$headers, $body] = explode("\r\n\r\n", $message, 2);
            // mail() vuole To e Subject a parte.
            $headers = preg_replace('/^(To|Subject): .*(\r\n[ \t].*)*\r\n/m', '', $headers . "\r\n");
            if (!@mail($to, self::header($subject), $body, rtrim((string) $headers), '-f' . $from)) {
                throw new MailException('La funzione mail() del server ha rifiutato il messaggio.');
            }
            return;
        }

        $auth = Settings::get('smtp_auth') ?: 'password';
        $p = OAuth::PROVIDERS[$auth] ?? null;
        $host = Settings::get('smtp_host') ?: ($p['host'] ?? '');
        $port = (int) (Settings::get('smtp_port') ?: ($p['port'] ?? 587));
        $secure = Settings::get('smtp_secure') ?: ($p['secure'] ?? 'tls');
        if ($host === '') {
            throw new MailException('Server SMTP non impostato.');
        }
        $credentials = match ($auth) {
            'none' => null,
            'microsoft', 'google' => ['type' => 'xoauth2', 'user' => Settings::get('oauth_user') ?: Settings::get('smtp_user') ?: $from, 'token' => OAuth::accessToken($auth)],
            default => ['type' => 'password', 'user' => Settings::get('smtp_user'), 'pass' => OAuth::secret('smtp_pass')],
        };
        $helo = parse_url((string) \GF\Core\Config::get('app.url', ''), PHP_URL_HOST) ?: 'localhost';
        (new Smtp($host, $port, $secure, $helo))->send($from, [$to], $message, $credentials);
    }

    /** Messaggio MIME completo (testo, più HTML facoltativo). */
    public static function build(string $from, string $fromName, string $to, string $subject, string $text, ?string $html, ?string $replyTo): string
    {
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
        $h = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . ($fromName !== '' ? self::displayName($fromName) . ' ' : '') . '<' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::header($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        if ($replyTo !== null) {
            $h[] = 'Reply-To: <' . $replyTo . '>';
        }
        $part = fn (string $type, string $body) => "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
        if ($html === null) {
            return implode("\r\n", $h) . "\r\n" . $part('text/plain', $text) . "\r\n";
        }
        $b = 'b' . bin2hex(random_bytes(12));
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        return implode("\r\n", $h) . "\r\n\r\n--$b\r\n" . $part('text/plain', $text) . "\r\n--$b\r\n" . $part('text/html', $html) . "\r\n--$b--\r\n";
    }

    private static function displayName(string $name): string
    {
        $v = self::header($name);
        return $v === trim(preg_replace('/[\r\n\t]+/', ' ', $name) ?? '') ? '"' . addcslashes($v, '"\\') . '"' : $v;
    }

    /** Intestazione codificata (RFC 2047), senza a capo: niente iniezione di intestazioni. */
    private static function header(string $value): string
    {
        $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value) ?? '');
        return preg_match('/^[\x20-\x7E]*$/', $value) ? $value : mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n ");
    }
}
