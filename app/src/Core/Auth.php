<?php
declare(strict_types=1);

namespace GF\Core;

/**
 * Autenticazione in due fasi: password → secondo fattore (TOTP o codice di recupero).
 * La 2FA è obbligatoria: un utente senza TOTP attivo deve configurarlo prima di accedere.
 */
final class Auth
{
    public const REAUTH_WINDOW = 300;      // secondi di validità della ri-autenticazione
    public const MAX_SESSION = 43200;      // durata massima assoluta della sessione (12 h)
    public const PENDING_TTL = 300;        // tempo per inserire il secondo fattore

    private static ?array $user = null;

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $uid = $_SESSION['uid'] ?? null;
        if (!$uid || ($_SESSION['auth'] ?? '') !== 'full') {
            return null;
        }
        if (time() - ($_SESSION['login_at'] ?? 0) > self::MAX_SESSION) {
            self::logout();
            return null;
        }
        $u = Database::one("SELECT * FROM gf_users WHERE id = ? AND status = 'active' AND totp_enabled = 1", [$uid]);
        // Cambio password o reset della 2FA invalidano le altre sessioni aperte.
        if (!$u || !hash_equals(self::fingerprint($u), (string) ($_SESSION['auth_fp'] ?? ''))) {
            self::logout();
            return null;
        }
        return self::$user = $u;
    }

    public static function id(): int
    {
        return ($_SESSION['auth'] ?? '') === 'full' ? (int) $_SESSION['uid'] : 0;
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    /** Ruolo Autore (modulo authors): solo i propri contenuti, senza pubblicazione diretta. */
    public static function isAuthor(): bool
    {
        return (self::user()['role'] ?? '') === 'author';
    }

    /** Impronta delle credenziali legata alla sessione: cambia con password o segreto TOTP. */
    private static function fingerprint(array $u): string
    {
        return hash('sha256', $u['password_hash'] . '|' . $u['totp_secret_enc']);
    }

    /** Dopo il cambio della propria password: la sessione corrente resta valida, le altre no. */
    public static function refreshFingerprint(): void
    {
        $u = Database::one('SELECT password_hash, totp_secret_enc FROM gf_users WHERE id = ?', [self::id()]);
        $_SESSION['auth_fp'] = $u ? self::fingerprint($u) : '';
        self::$user = null;
    }

    private static function limiter(): RateLimiter
    {
        return new RateLimiter(5, 900);
    }

    /** @return string 'ok-totp' | 'ok-enroll' | messaggio di errore */
    public static function attemptPassword(string $email, string $password): string
    {
        $email = mb_strtolower(trim($email));
        // Il tentativo viene registrato PRIMA della verifica: richieste parallele non superano il limite.
        $blocked = false;
        foreach (['login-ip|' . client_ip(), 'login-user|' . $email] as $k) {
            $blocked = !self::limiter()->hit($k) || $blocked;
        }
        if ($blocked) {
            Audit::log('login.blocked', $email);
            return 'Troppi tentativi. Riprova tra 15 minuti.';
        }
        $u = Database::one('SELECT * FROM gf_users WHERE email = ?', [$email]);
        // Hash fittizio: tempo di risposta simile anche se l'utente non esiste.
        $hash = $u['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$RjNjY0pOR0hvN0h4bU9Jdw$azso3kxoSN/XeGJxvF8yTcqxPjy7Cms8fxBn0CR73HA';
        $ok = password_verify($password, $hash);
        if (!$u || !$ok || $u['status'] !== 'active') {
            Audit::log('login.failed', $email, $u['id'] ?? null);
            return 'Email o password non corretti.';
        }
        if (password_needs_rehash($u['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            Database::run('UPDATE gf_users SET password_hash = ? WHERE id = ?', [Crypto::hashPassword($password), $u['id']]);
        }
        Session::regenerate();
        $_SESSION = array_intersect_key($_SESSION, ['_csrf' => 1, '_last' => 1]);
        $_SESSION['pending_uid'] = (int) $u['id'];
        $_SESSION['pending_at'] = time();
        return $u['totp_enabled'] ? 'ok-totp' : 'ok-enroll';
    }

    public static function pendingUser(): ?array
    {
        $uid = $_SESSION['pending_uid'] ?? null;
        if (!$uid || time() - ($_SESSION['pending_at'] ?? 0) > self::PENDING_TTL) {
            unset($_SESSION['pending_uid'], $_SESSION['pending_at'], $_SESSION['enroll_secret']);
            return null;
        }
        return Database::one("SELECT * FROM gf_users WHERE id = ? AND status = 'active'", [$uid]);
    }

    /**
     * Verifica un codice TOTP (6 cifre) o un codice di recupero per l'utente indicato.
     * L'aggiornamento di totp_last_step è condizionale: due richieste concorrenti con lo stesso codice non passano entrambe.
     */
    public static function verifySecondFactor(array $u, string $code, string $limiterKey): bool|string
    {
        $key = $limiterKey . '|' . $u['id'];
        if (!self::limiter()->hit($key)) {
            Audit::log('2fa.blocked', '', (int) $u['id']);
            return 'Troppi tentativi. Riprova tra 15 minuti.';
        }
        $code = strtoupper(trim($code));
        $ok = false;
        $method = 'totp';
        if (preg_match('/^\d{3}\s?\d{3}$/', $code)) {
            $secret = Crypto::decrypt((string) $u['totp_secret_enc']);
            $step = Totp::verify($secret, $code, $u['totp_last_step'] !== null ? (int) $u['totp_last_step'] : null);
            $ok = $step !== null && Database::run('UPDATE gf_users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', [$step, $u['id'], $step]) === 1;
        } elseif (preg_match('/^[0-9A-F]{6}-?[0-9A-F]{6}$/', $code)) {
            $method = 'recovery';
            $normalized = substr($code, 0, 6) . '-' . substr(str_replace('-', '', $code), 6);
            foreach (Database::all('SELECT id, code_hash FROM gf_recovery_codes WHERE user_id = ? AND used_at IS NULL', [$u['id']]) as $rc) {
                if (password_verify($normalized, $rc['code_hash'])) {
                    $ok = Database::run('UPDATE gf_recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$rc['id']]) === 1;
                    break;
                }
            }
        }
        if (!$ok) {
            Audit::log('2fa.failed', $method, (int) $u['id']);
            return 'Codice non valido.';
        }
        self::limiter()->clear($key);
        if ($method === 'recovery') {
            Audit::log('2fa.recovery_code_used', 'Codici rimasti: ' . self::remainingCodes((int) $u['id']), (int) $u['id']);
        }
        return true;
    }

    public static function completeLogin(array $u): void
    {
        Session::regenerate();
        // Nuovo token CSRF con il nuovo livello di privilegio.
        unset($_SESSION['pending_uid'], $_SESSION['pending_at'], $_SESSION['enroll_secret'], $_SESSION['_csrf']);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['auth_fp'] = self::fingerprint(Database::one('SELECT password_hash, totp_secret_enc FROM gf_users WHERE id = ?', [$u['id']]) ?? $u);
        $_SESSION['auth'] = 'full';
        $_SESSION['login_at'] = time();
        $_SESSION['reauth_at'] = time();
        self::$user = null;
        Database::run('UPDATE gf_users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
        self::limiter()->clear('login-ip|' . client_ip());
        self::limiter()->clear('login-user|' . $u['email']);
        Audit::log('login.success', '', (int) $u['id']);
    }

    public static function recentlyAuthenticated(): bool
    {
        return time() - ($_SESSION['reauth_at'] ?? 0) <= self::REAUTH_WINDOW;
    }

    public static function markReauth(): void
    {
        $_SESSION['reauth_at'] = time();
    }

    public static function logout(): void
    {
        self::$user = null;
        Session::destroy();
    }

    /** Genera 10 nuovi codici di recupero (invalida i precedenti). Restituisce i codici in chiaro, da mostrare una sola volta. */
    public static function newRecoveryCodes(int $userId): array
    {
        Database::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$userId]);
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = $c = strtoupper(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
            Database::insert('gf_recovery_codes', ['user_id' => $userId, 'code_hash' => password_hash($c, PASSWORD_DEFAULT), 'created_at' => date('Y-m-d H:i:s')]);
        }
        return $codes;
    }

    public static function remainingCodes(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM gf_recovery_codes WHERE user_id = ? AND used_at IS NULL', [$userId]);
    }
}
