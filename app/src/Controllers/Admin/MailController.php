<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Response;
use GF\Mail\MailException;
use GF\Mail\Mailer;
use GF\Mail\OAuth;
use GF\Repositories\Settings;

/**
 * Impostazioni email (solo amministratori): mittente, SMTP con password o OAuth (Microsoft 365, Gmail), mail() di PHP.
 * Salvare, collegare e scollegare richiedono password + 2FA recenti; i segreti sono cifrati e mai mostrati.
 */
final class MailController extends Base
{
    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') !== 'test' && ($r = $this->needsReauth('/admin/email'))) {
                return $r;
            }
            return match ($this->in('action')) {
                'save' => $this->save(),
                'test' => $this->test(),
                'connect' => $this->connect(),
                'disconnect' => $this->disconnect(),
                default => $this->back('/admin/email'),
            };
        }
        return $this->view('mail', [
            's' => Settings::all(),
            'hasPass' => OAuth::secret('smtp_pass') !== '',
            'hasClientSecret' => OAuth::secret('oauth_client_secret') !== '',
            'connected' => OAuth::secret('oauth_refresh') !== '',
            'redirectUri' => OAuth::redirectUri(),
            'me' => (string) (Auth::user()['email'] ?? ''),
        ], 'Email');
    }

    /**
     * Pagina pubblica di ritorno dal provider: è una navigazione da un altro sito, quindi il cookie di sessione
     * (SameSite=Strict) non arriva. Rimanda, dallo stesso sito, alla pagina che verifica state e sessione.
     */
    public static function bounce(): Response
    {
        $q = array_intersect_key(array_filter($_GET, 'is_string'), array_flip(['code', 'state', 'error', 'error_description']));
        $to = e('/admin/email/oauth/fine?' . http_build_query($q));
        $html = '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="robots" content="noindex"><meta name="referrer" content="no-referrer">'
            . '<meta http-equiv="refresh" content="0;url=' . $to . '"><title>Collegamento account</title></head>'
            . '<body><p><a href="' . $to . '">Continua</a></p></body></html>';
        return Response::html($html);
    }

    /** Ritorno dal consenso Microsoft/Google (dopo bounce, con la sessione). */
    public function oauthCallback(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        try {
            $email = OAuth::callback($_GET);
        } catch (MailException $e) {
            return $this->back('/admin/email', $e->getMessage(), 'error');
        }
        Audit::log('mail.oauth', Settings::get('smtp_auth') . ' collegato');
        return $this->back('/admin/email', 'Account collegato' . ($email !== '' ? ': ' . $email : '') . '. Invia un messaggio di prova per verificare.');
    }

    private function save(): Response
    {
        $errors = [];
        $transport = in_array($this->in('mail_transport'), ['smtp', 'mail', ''], true) ? $this->in('mail_transport') : '';
        $from = trim($this->in('mail_from'));
        if ($transport !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Indirizzo del mittente non valido.';
        }
        $auth = isset(Mailer::AUTH[$this->in('smtp_auth')]) ? $this->in('smtp_auth') : 'password';
        $secure = isset(Mailer::SECURE[$this->in('smtp_secure')]) ? $this->in('smtp_secure') : 'tls';
        $host = strtolower(trim($this->in('smtp_host')));
        if ($host !== '' && !preg_match('/^[a-z0-9.-]+$/', $host)) {
            $errors[] = 'Server SMTP non valido (solo il nome, senza protocollo).';
        }
        $port = $this->in('smtp_port') === '' ? '' : (string) (int) $this->in('smtp_port');
        if ($port !== '' && ((int) $port < 1 || (int) $port > 65535)) {
            $errors[] = 'Porta non valida.';
        }
        if ($transport === 'smtp' && $host === '' && !isset(OAuth::PROVIDERS[$auth])) {
            $errors[] = 'Indica il server SMTP.';
        }
        $tenant = trim($this->in('oauth_tenant'));
        if ($tenant !== '' && !preg_match('/^[A-Za-z0-9.-]{1,100}$/', $tenant)) {
            $errors[] = 'Tenant Microsoft non valido (usa common, il dominio o l’ID del tenant).';
        }
        if ($errors) {
            return $this->back('/admin/email', implode(' ', $errors), 'error');
        }
        foreach ([
            'mail_transport' => $transport, 'mail_from' => $from, 'mail_from_name' => mb_substr(trim($this->in('mail_from_name')), 0, 100),
            'smtp_host' => $host, 'smtp_port' => $port, 'smtp_secure' => $secure, 'smtp_auth' => $auth,
            'smtp_user' => mb_substr(trim($this->in('smtp_user')), 0, 200),
            'oauth_client_id' => mb_substr(trim($this->in('oauth_client_id')), 0, 200), 'oauth_tenant' => $tenant,
        ] as $k => $v) {
            Settings::set($k, $v);
        }
        foreach (['smtp_pass', 'oauth_client_secret'] as $k) {
            if ($this->in("clear_$k") !== '') {
                OAuth::setSecret($k, '');
            } elseif ($this->in($k) !== '') {
                OAuth::setSecret($k, $this->in($k));
            }
        }
        Audit::log('mail.settings', "trasporto: $transport; autenticazione: $auth");
        return $this->back('/admin/email', 'Impostazioni email salvate.');
    }

    private function test(): Response
    {
        $to = (string) (Auth::user()['email'] ?? '');
        $site = Settings::get('site_name');
        try {
            Mailer::send($to, 'Prova email da ' . $site, "Questo è un messaggio di prova inviato dal pannello di $site.\nSe lo leggi, l’invio delle email funziona.",
                '<p>Questo è un messaggio di prova inviato dal pannello di <strong>' . e($site) . '</strong>.</p><p>Se lo leggi, l’invio delle email funziona.</p>');
        } catch (MailException $e) {
            Audit::log('mail.test', 'non riuscito');
            return $this->back('/admin/email', 'Invio non riuscito: ' . $e->getMessage(), 'error');
        }
        Audit::log('mail.test', 'inviato');
        return $this->back('/admin/email', "Messaggio di prova inviato a $to.");
    }

    private function connect(): Response
    {
        try {
            return Response::redirect(OAuth::authorizeUrl($this->in('provider')), 303);
        } catch (MailException $e) {
            return $this->back('/admin/email', $e->getMessage(), 'error');
        }
    }

    private function disconnect(): Response
    {
        OAuth::setSecret('oauth_refresh', '');
        Settings::set('oauth_user', '');
        Audit::log('mail.oauth', 'scollegato');
        return $this->back('/admin/email', 'Account scollegato. Revoca l’accesso anche dal tuo account Microsoft o Google se non lo usi più.');
    }
}
