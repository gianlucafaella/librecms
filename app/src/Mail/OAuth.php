<?php
declare(strict_types=1);

namespace GF\Mail;

use GF\Core\Crypto;
use GF\Repositories\Settings;

/**
 * OAuth 2.0 per l'invio SMTP con Microsoft 365 e Gmail (authorization code + PKCE).
 * L'amministratore registra la propria app (Entra ID / Google Cloud) e incolla client id e secret;
 * il refresh token è salvato cifrato, l'access token si chiede a ogni invio e non viene salvato.
 */
final class OAuth
{
    public const PROVIDERS = [
        'microsoft' => [
            'label' => 'Microsoft 365 / Outlook',
            'auth' => 'https://login.microsoftonline.com/{tenant}/oauth2/v2.0/authorize',
            'token' => 'https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token',
            'scope' => 'https://outlook.office.com/SMTP.Send offline_access openid email',
            'host' => 'smtp.office365.com', 'port' => 587, 'secure' => 'tls',
        ],
        'google' => [
            'label' => 'Gmail / Google Workspace',
            'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'scope' => 'https://mail.google.com/ openid email',
            'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl',
        ],
    ];

    /** Indirizzo di ritorno da registrare nell'app del provider. */
    public static function redirectUri(): string
    {
        return url('/admin/email/oauth');
    }

    public static function secret(string $name): string
    {
        $enc = Settings::get($name);
        try {
            return $enc !== '' ? Crypto::decrypt($enc) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    public static function setSecret(string $name, string $value): void
    {
        Settings::set($name, $value === '' ? '' : Crypto::encrypt($value));
    }

    private static function endpoint(string $provider, string $kind): string
    {
        $tenant = Settings::get('oauth_tenant') ?: 'common';
        $url = str_replace('{tenant}', rawurlencode($tenant), self::PROVIDERS[$provider][$kind]);
        $override = (string) getenv('GF_OAUTH_TOKEN_URL'); // solo test: finto server locale
        if ($kind === 'token' && $override !== '' && preg_match('#^http://(127\.0\.0\.1|localhost):\d+/#', $override)) {
            return $override;
        }
        return $url;
    }

    /** URL di consenso; state e verificatore PKCE restano nella sessione dell'amministratore. */
    public static function authorizeUrl(string $provider): string
    {
        if (!isset(self::PROVIDERS[$provider]) || Settings::get('oauth_client_id') === '') {
            throw new MailException('Scegli il provider e salva il client id prima di collegare l’account.');
        }
        $state = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $_SESSION['mail_oauth'] = ['provider' => $provider, 'state' => $state, 'verifier' => $verifier, 'time' => time()];
        $params = [
            'client_id' => Settings::get('oauth_client_id'),
            'response_type' => 'code',
            'redirect_uri' => self::redirectUri(),
            'scope' => self::PROVIDERS[$provider]['scope'],
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'consent',
        ];
        if ($provider === 'google') {
            $params['access_type'] = 'offline'; // per ricevere il refresh token
        }
        return self::endpoint($provider, 'auth') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** Ritorno dal provider: scambia il codice, salva il refresh token cifrato. Restituisce l'indirizzo collegato. */
    public static function callback(array $q): string
    {
        $s = $_SESSION['mail_oauth'] ?? null;
        unset($_SESSION['mail_oauth']);
        if (!is_array($s) || !is_string($q['state'] ?? null) || !hash_equals($s['state'], $q['state']) || time() - $s['time'] > 600) {
            throw new MailException('Collegamento scaduto o non valido: riprova da Email → Collega.');
        }
        if (isset($q['error'])) {
            throw new MailException('Il provider ha negato l’accesso: ' . mb_substr((string) ($q['error_description'] ?? $q['error']), 0, 200));
        }
        $res = self::token($s['provider'], [
            'grant_type' => 'authorization_code',
            'code' => (string) ($q['code'] ?? ''),
            'redirect_uri' => self::redirectUri(),
            'code_verifier' => $s['verifier'],
        ]);
        if (empty($res['refresh_token'])) {
            throw new MailException('Il provider non ha restituito un refresh token (manca il permesso offline_access?).');
        }
        // id_token ricevuto direttamente dal provider su TLS: basta leggerne l'indirizzo.
        $claims = json_decode(base64_decode(strtr(explode('.', (string) ($res['id_token'] ?? ''))[1] ?? '', '-_', '+/')) ?: 'null', true);
        $email = is_array($claims) ? (string) ($claims['email'] ?? $claims['preferred_username'] ?? '') : '';
        self::setSecret('oauth_refresh', $res['refresh_token']);
        Settings::set('smtp_auth', $s['provider']);
        Settings::set('oauth_user', filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '');
        return Settings::get('oauth_user');
    }

    /** Access token nuovo (con rotazione del refresh token se il provider ne invia uno). */
    public static function accessToken(string $provider): string
    {
        $refresh = self::secret('oauth_refresh');
        if ($refresh === '') {
            throw new MailException('Account non collegato: usa «Collega account» in Email.');
        }
        $res = self::token($provider, ['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'scope' => self::PROVIDERS[$provider]['scope']]);
        if (!empty($res['refresh_token']) && $res['refresh_token'] !== $refresh) {
            self::setSecret('oauth_refresh', $res['refresh_token']);
        }
        return (string) $res['access_token'];
    }

    private static function token(string $provider, array $params): array
    {
        $ch = curl_init(self::endpoint($provider, 'token'));
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($params + ['client_id' => Settings::get('oauth_client_id'), 'client_secret' => self::secret('oauth_client_secret')]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $res = json_decode($body, true);
        if ($code !== 200 || !is_array($res) || empty($res['access_token'])) {
            $why = is_array($res) ? (string) ($res['error_description'] ?? $res['error'] ?? '') : $err;
            throw new MailException('Richiesta del token non riuscita' . ($why !== '' ? ': ' . mb_substr($why, 0, 200) : " (HTTP $code)"));
        }
        return $res;
    }
}
