<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Services\ApiTokens;

/** /admin/security: password, codici di recupero, 2FA del proprio account. */
final class SecurityController extends Base
{
    public function index(): Response
    {
        $u = Auth::user();
        return $this->view('security', [
            'codesLeft' => Auth::remainingCodes((int) $u['id']),
            'mustChange' => (bool) $u['must_change_password'],
            'tokens' => ApiTokens::forUser((int) $u['id']),
            'newToken' => $this->takeOnce('show_token'),
            'sessions' => DB::all("SELECT action, ip, created_at FROM gf_audit_log WHERE user_id = ? AND action IN ('login.success','login.failed','2fa.failed','2fa.recovery_code_used') ORDER BY id DESC LIMIT 10", [$u['id']]),
        ], 'Sicurezza');
    }

    public function password(): Response
    {
        $u = Auth::user();
        // Al primo accesso (password temporanea) basta la password attuale; altrimenti serve la ri-autenticazione.
        if (!$u['must_change_password'] && ($r = $this->needsReauth('/admin/security'))) {
            return $r;
        }
        $current = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['password'] ?? '');
        if (!password_verify($current, $u['password_hash'])) {
            return $this->back('/admin/security', 'Password attuale non corretta.', 'error');
        }
        if ($msg = AuthController::passwordProblem($new, $u['email'])) {
            return $this->back('/admin/security', $msg, 'error');
        }
        if ($new !== ($_POST['password2'] ?? '') || $new === $current) {
            return $this->back('/admin/security', 'Le password non coincidono o sono uguali alla precedente.', 'error');
        }
        DB::run('UPDATE gf_users SET password_hash = ?, must_change_password = 0, updated_at = NOW() WHERE id = ?', [Crypto::hashPassword($new), $u['id']]);
        \GF\Core\Session::regenerate();
        Auth::refreshFingerprint(); // le altre sessioni aperte vengono chiuse
        Audit::log('password.changed');
        return $this->back('/admin/security', 'Password aggiornata.');
    }

    public function regenerateCodes(): Response
    {
        if ($r = $this->needsReauth('/admin/security')) {
            return $r;
        }
        $_SESSION['show_codes'] = Auth::newRecoveryCodes(Auth::id());
        Audit::log('2fa.recovery_regenerated');
        return Response::redirect('/admin/security/codici', 303);
    }

    public function showCodes(): Response
    {
        $codes = $_SESSION['show_codes'] ?? null;
        unset($_SESSION['show_codes']); // mostrati una sola volta
        if (!$codes) {
            return Response::redirect('/admin/security', 303);
        }
        return $this->view('codes', ['codes' => $codes], 'Codici di recupero');
    }

    /** Reimposta la propria 2FA (es. nuovo telefono): logout e nuova configurazione al login. */
    public function resetTotp(): Response
    {
        if ($r = $this->needsReauth('/admin/security')) {
            return $r;
        }
        $id = Auth::id();
        DB::run('UPDATE gf_users SET totp_enabled = 0, totp_secret_enc = NULL, totp_last_step = NULL WHERE id = ?', [$id]);
        DB::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$id]);
        Audit::log('2fa.reset');
        Auth::logout();
        return Response::redirect('/admin/login', 303);
    }

    /** Crea un token API personale (mostrato una sola volta). */
    public function createToken(): Response
    {
        if ((Auth::user()['role'] ?? '') === 'author') {
            return $this->forbidden();
        }
        if ($r = $this->needsReauth('/admin/security')) {
            return $r;
        }
        $days = in_array((int) $this->in('days'), [30, 90, 365], true) ? (int) $this->in('days') : null;
        $scopes = array_filter((array) ($_POST['scopes'] ?? []), 'is_string');
        $_SESSION['show_token'] = ApiTokens::create(Auth::id(), $this->in('name'), $scopes, $days);
        Audit::log('api.token_created', $this->in('name') . ' [' . implode(' ', $scopes) . ']');
        return Response::redirect('/admin/security#token', 303);
    }

    public function revokeToken(int $id): Response
    {
        $ok = ApiTokens::revoke(Auth::id(), $id);
        if ($ok) {
            Audit::log('api.token_revoked', "#$id");
        }
        return $this->back('/admin/security#token', $ok ? 'Token revocato.' : 'Token non trovato.', $ok ? 'ok' : 'error');
    }

    private function takeOnce(string $key): mixed
    {
        $v = $_SESSION[$key] ?? null;
        unset($_SESSION[$key]);
        return $v;
    }
}
