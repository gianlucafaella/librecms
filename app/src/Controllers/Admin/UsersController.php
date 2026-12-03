<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Crypto;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Core\Session;

/** Gestione account (solo amministratori, con ri-autenticazione). I nuovi utenti configurano la 2FA al primo accesso. */
final class UsersController extends Base
{
    /** Ruoli assegnabili: Autore solo con il modulo authors. */
    public static function roles(): array
    {
        return ['admin' => 'Amministratore', 'editor' => 'Editor'] + (module('authors') ? ['author' => 'Autore'] : []);
    }

    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($r = $this->needsReauth('/admin/utenti')) {
            return $r;
        }
        $temp = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = mb_strtolower($this->in('email'));
            $name = $this->in('name');
            $role = isset(self::roles()[$this->in('role')]) ? $this->in('role') : 'editor';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') {
                return $this->back('/admin/utenti', 'Email o nome non validi.', 'error');
            }
            if (DB::value('SELECT id FROM gf_users WHERE email = ?', [$email])) {
                return $this->back('/admin/utenti', 'Esiste già un utente con questa email.', 'error');
            }
            $temp = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=') . '!7a';
            $uid = DB::insert('gf_users', ['email' => $email, 'display_name' => $name, 'password_hash' => Crypto::hashPassword($temp), 'role' => $role,
                'must_change_password' => 1, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
            if ($role === 'author') {
                \GF\Modules\Authors::ensureProfile($uid, $name);
            }
            Audit::log('user.create', "$email ($role)");
            Session::flash('temp', $email . '|' . $temp);
            return $this->back('/admin/utenti', 'Utente creato.');
        }
        $flash = Session::flash('temp');
        return $this->view('users', [
            'rows' => DB::all('SELECT id, email, display_name, role, status, totp_enabled, last_login_at FROM gf_users ORDER BY id'),
            'temp' => $flash ? explode('|', $flash, 2) : null,
        ], 'Utenti');
    }

    public function update(int $id): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($r = $this->needsReauth('/admin/utenti')) {
            return $r;
        }
        $u = DB::one('SELECT * FROM gf_users WHERE id = ?', [$id]);
        if (!$u) {
            return (new DashboardController())->notFound();
        }
        $action = $this->in('action');
        $self = $id === Auth::id();
        $admins = (int) DB::value("SELECT COUNT(*) FROM gf_users WHERE role = 'admin' AND status = 'active'");
        $isLastAdmin = $u['role'] === 'admin' && $u['status'] === 'active' && $admins <= 1;

        switch ($action) {
            case 'toggle':
                if ($self || ($isLastAdmin && $u['status'] === 'active')) {
                    return $this->back('/admin/utenti', 'Non puoi disattivare il tuo account o l’ultimo amministratore.', 'error');
                }
                DB::run('UPDATE gf_users SET status = ?, updated_at = NOW() WHERE id = ?', [$u['status'] === 'active' ? 'disabled' : 'active', $id]);
                break;
            case 'role':
                if ($self || $isLastAdmin) {
                    return $this->back('/admin/utenti', 'Non puoi cambiare il tuo ruolo o quello dell’ultimo amministratore.', 'error');
                }
                $role = $this->in('role');
                if (!isset(self::roles()[$role])) {
                    return $this->back('/admin/utenti', 'Ruolo non valido.', 'error');
                }
                DB::run('UPDATE gf_users SET role = ?, updated_at = NOW() WHERE id = ?', [$role, $id]);
                if ($role === 'author') {
                    \GF\Modules\Authors::ensureProfile($id, $u['display_name']);
                }
                break;
            case 'reset2fa':
                // L'utente dovrà riconfigurare la 2FA al prossimo accesso; i codici di recupero vengono invalidati.
                DB::run('UPDATE gf_users SET totp_enabled = 0, totp_secret_enc = NULL, totp_last_step = NULL, updated_at = NOW() WHERE id = ?', [$id]);
                DB::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$id]);
                break;
            case 'delete':
                if ($self || $isLastAdmin) {
                    return $this->back('/admin/utenti', 'Non puoi eliminare il tuo account o l’ultimo amministratore.', 'error');
                }
                DB::run('DELETE FROM gf_users WHERE id = ?', [$id]);
                break;
            default:
                return $this->back('/admin/utenti', 'Azione non valida.', 'error');
        }
        Audit::log('user.' . $action, $u['email']);
        return $this->back('/admin/utenti', 'Utente aggiornato.');
    }
}
