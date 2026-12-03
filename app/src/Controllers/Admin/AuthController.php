<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Controllers\InstallController;
use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Crypto;
use GF\Core\Database;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Core\Totp;
use GF\Repositories\Settings;

final class AuthController extends Base
{
    public function login(): Response
    {
        if (Auth::user()) {
            return Response::redirect('/admin', 303);
        }
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $r = Auth::attemptPassword($this->in('email'), (string) ($_POST['password'] ?? ''));
            if ($r === 'ok-totp') {
                return Response::redirect('/admin/login/2fa', 303);
            }
            if ($r === 'ok-enroll') {
                return Response::redirect('/admin/login/configura-2fa', 303);
            }
            $error = $r;
        }
        return $this->view('login', ['error' => $error, 'email' => $this->in('email')], 'Accedi');
    }

    public function twoFactor(): Response
    {
        $u = Auth::pendingUser();
        if (!$u || !$u['totp_enabled']) {
            return $this->back('/admin/login', 'Sessione di accesso scaduta, ripeti il login.', 'error');
        }
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $r = Auth::verifySecondFactor($u, $this->in('code'), 'login-2fa');
            if ($r === true) {
                Auth::completeLogin($u);
                return Response::redirect($u['must_change_password'] ? '/admin/security' : '/admin', 303);
            }
            $error = $r;
        }
        return $this->view('two-factor', ['error' => $error], 'Verifica in due passaggi');
    }

    /** Configurazione obbligatoria della 2FA per utenti che non l'hanno ancora attivata. */
    public function enroll(): Response
    {
        $u = Auth::pendingUser();
        if (!$u || $u['totp_enabled']) {
            return $this->back('/admin/login', 'Sessione di accesso scaduta, ripeti il login.', 'error');
        }
        $_SESSION['enroll_secret'] ??= Totp::generateSecret();
        $secret = $_SESSION['enroll_secret'];
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $limiter = new RateLimiter(10, 900);
            $key = 'enroll|' . $u['id'];
            $step = $limiter->hit($key) ? Totp::verify($secret, $this->in('code')) : null;
            if ($step !== null) {
                Database::run('UPDATE gf_users SET totp_secret_enc = ?, totp_enabled = 1, totp_last_step = ?, updated_at = NOW() WHERE id = ?', [Crypto::encrypt($secret), $step, $u['id']]);
                $codes = Auth::newRecoveryCodes((int) $u['id']);
                Audit::log('2fa.enabled', '', (int) $u['id']);
                $limiter->clear($key);
                Auth::completeLogin($u);
                $_SESSION['show_codes'] = $codes;
                return Response::redirect('/admin/security/codici', 303);
            }
            $error = 'Codice non valido. Controlla l’ora del telefono e riprova.';
        }
        return $this->view('enroll', ['error' => $error, 'secret' => $secret, 'uri' => Totp::uri($secret, $u['email'], Settings::get('site_name', 'CMS'))], 'Configura la verifica in due passaggi');
    }

    /** Ri-autenticazione per operazioni sensibili: password + secondo fattore. */
    public function reauth(): Response
    {
        $u = Auth::user();
        $next = (string) ($_GET['next'] ?? '/admin');
        if (!str_starts_with($next, '/admin') || str_starts_with($next, '//')) {
            $next = '/admin';
        }
        $error = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $limiter = new RateLimiter(5, 900);
            $key = 'reauth|' . $u['id'];
            if (!$limiter->hit($key)) {
                $error = 'Troppi tentativi. Riprova tra 15 minuti.';
            } elseif (!password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
                Audit::log('reauth.failed', 'password');
                $error = 'Password non corretta.';
            } else {
                $r = Auth::verifySecondFactor($u, $this->in('code'), 'reauth');
                if ($r === true) {
                    $limiter->clear($key);
                    Auth::markReauth();
                    Audit::log('reauth.success');
                    return Response::redirect($next, 303);
                }
                $error = $r;
            }
        }
        return $this->view('reauth', ['error' => $error, 'next' => $next], 'Conferma la tua identità');
    }

    public function logout(): Response
    {
        if (Auth::id()) {
            Audit::log('logout');
        }
        Auth::logout();
        return Response::redirect('/admin/login', 303);
    }

    public static function passwordProblem(string $pass, string $email): ?string
    {
        return InstallController::passwordProblem($pass, $email);
    }
}
