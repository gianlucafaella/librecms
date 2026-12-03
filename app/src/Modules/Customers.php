<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;
use GF\Core\Session;
use GF\Mail\Mailer;
use GF\Repositories\Settings;

/**
 * Modulo shop, account dei clienti (tabella gf_customers, separata dagli utenti del pannello).
 * Registrazione con conferma via email, accesso con password, nuova password via email. Le risposte non rivelano
 * se un indirizzo è registrato; i token valgono una volta sola e sono salvati come hash. La sessione è quella del
 * sito (chiave «customer»): uscire dall'account non chiude un'eventuale sessione del pannello.
 */
final class Customers
{
    public const MIN_PASSWORD = 10;
    private const TOKEN_TTL = ['verify' => 172800, 'reset' => 3600];

    public static function current(): ?array
    {
        $id = (int) ($_SESSION['customer'] ?? 0);
        return $id ? DB::one('SELECT * FROM gf_customers WHERE id = ? AND verified_at IS NOT NULL', [$id]) : null;
    }

    public static function passwordError(string $password, string $email = ''): ?string
    {
        return match (true) {
            mb_strlen($password) < self::MIN_PASSWORD => 'La password deve avere almeno ' . self::MIN_PASSWORD . ' caratteri.',
            mb_strlen($password) > 200 => 'Password troppo lunga.',
            $email !== '' && stripos($password, strtok($email, '@')) !== false => 'La password non deve contenere il tuo indirizzo email.',
            default => null,
        };
    }

    /** Nuovo token monouso: restituisce il valore in chiaro da mettere nel link (nel database solo l'hash). */
    private static function token(int $id, string $type): string
    {
        $token = bin2hex(random_bytes(32));
        DB::run('UPDATE gf_customers SET token_hash = ?, token_type = ?, token_expires = ? WHERE id = ?',
            [hash('sha256', $token), $type, date('Y-m-d H:i:s', time() + self::TOKEN_TTL[$type]), $id]);
        return $token;
    }

    /** Cliente del token valido (e lo consuma). */
    private static function consume(string $token, string $type): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $c = DB::one('SELECT * FROM gf_customers WHERE token_hash = ? AND token_type = ? AND token_expires > ?', [hash('sha256', $token), $type, date('Y-m-d H:i:s')]);
        if ($c) {
            DB::run('UPDATE gf_customers SET token_hash = NULL, token_type = NULL, token_expires = NULL WHERE id = ?', [$c['id']]);
        }
        return $c;
    }

    private static function mail(string $to, string $subject, string $text): void
    {
        try {
            Mailer::send($to, $subject . ' — ' . Settings::get('site_name'), $text . "\n\nSe non hai chiesto tu questa email, ignorala.");
        } catch (\Throwable) {
            \GF\Core\Audit::log('customer.mail_failed', $subject);
        }
    }

    /**
     * Registrazione: crea l'account non confermato e invia il link di conferma. Se l'email è già registrata
     * invia invece un avviso con il link per una nuova password (stessa risposta al visitatore).
     */
    public static function register(string $email, string $name, string $password): void
    {
        $existing = DB::one('SELECT * FROM gf_customers WHERE email = ?', [$email]);
        if ($existing && $existing['verified_at']) {
            self::mail($email, 'Hai già un account', "Qualcuno (forse tu) ha provato a registrarsi con questo indirizzo, che ha già un account.\n"
                . 'Se hai dimenticato la password, impostane una nuova: ' . url('/account/password/' . self::token((int) $existing['id'], 'reset') . '/'));
            return;
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($existing) { // registrazione mai confermata: si riparte con i nuovi dati
            DB::run('UPDATE gf_customers SET name = ?, password_hash = ? WHERE id = ?', [$name, $hash, $existing['id']]);
            $id = (int) $existing['id'];
        } else {
            $id = DB::insert('gf_customers', ['email' => $email, 'name' => $name, 'password_hash' => $hash, 'created_at' => date('Y-m-d H:i:s')]);
        }
        self::mail($email, 'Conferma il tuo account', "Ciao $name,\nconferma il tuo indirizzo per attivare l’account: "
            . url('/account/conferma/' . self::token($id, 'verify') . '/') . "\nIl link vale 48 ore.");
    }

    public static function verify(string $token): bool
    {
        $c = self::consume($token, 'verify');
        if (!$c) {
            return false;
        }
        DB::run('UPDATE gf_customers SET verified_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $c['id']]);
        self::login($c);
        return true;
    }

    /** Accesso: null se riuscito, altrimenti il messaggio (sempre lo stesso per email sconosciuta o password errata). */
    public static function attempt(string $email, string $password): ?string
    {
        $c = DB::one('SELECT * FROM gf_customers WHERE email = ?', [$email]);
        // Hash fittizio: stessi tempi di risposta anche per gli indirizzi non registrati.
        $ok = password_verify($password, $c['password_hash'] ?? '$2y$12$Gc94RkaYM4X8nPZEYvwSfeW.F.t5QetG6S0i1fKngISN60wu9S/Ai');
        if (!$c || !$ok) {
            return 'Email o password non corretti.';
        }
        if (!$c['verified_at']) {
            return 'Conferma prima il tuo indirizzo con il link che ti abbiamo inviato via email.';
        }
        if (password_needs_rehash($c['password_hash'], PASSWORD_DEFAULT)) {
            DB::run('UPDATE gf_customers SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $c['id']]);
        }
        self::login($c);
        return null;
    }

    private static function login(array $c): void
    {
        Session::regenerate(); // niente fissazione della sessione
        $_SESSION['customer'] = (int) $c['id'];
        DB::run('UPDATE gf_customers SET last_login_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $c['id']]);
    }

    public static function logout(): void
    {
        unset($_SESSION['customer']);
        Session::regenerate();
    }

    public static function requestReset(string $email): void
    {
        $c = DB::one('SELECT id FROM gf_customers WHERE email = ?', [$email]);
        if ($c) {
            self::mail($email, 'Nuova password', "Per impostare una nuova password apri questo link (vale un’ora):\n"
                . url('/account/password/' . self::token((int) $c['id'], 'reset') . '/'));
        }
    }

    /** Nuova password dal link: conferma anche l'email (il link è arrivato lì) e accede. */
    public static function reset(string $token, string $password): bool
    {
        $c = self::consume($token, 'reset');
        if (!$c) {
            return false;
        }
        DB::run('UPDATE gf_customers SET password_hash = ?, verified_at = COALESCE(verified_at, ?) WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $c['id']]);
        self::login($c);
        return true;
    }

    /** Ordini del cliente: quelli fatti da connesso e quelli come ospite con la stessa email (confermata). */
    public static function orders(array $c): array
    {
        return DB::all('SELECT * FROM gf_orders WHERE customer_id = ? OR email = ? ORDER BY id DESC', [$c['id'], $c['email']]);
    }

    public static function downloads(array $c): array
    {
        return DB::all("SELECT d.*, o.number FROM gf_order_downloads d JOIN gf_orders o ON o.id = d.order_id
            WHERE (o.customer_id = ? OR o.email = ?) AND o.status IN ('processing', 'shipped', 'completed') ORDER BY d.id DESC", [$c['id'], $c['email']]);
    }

    /** Eliminazione dell'account (gli ordini restano per gli obblighi fiscali, scollegati dall'account). */
    public static function delete(array $c): void
    {
        DB::run('UPDATE gf_orders SET customer_id = NULL WHERE customer_id = ?', [$c['id']]);
        DB::run('DELETE FROM gf_customers WHERE id = ?', [$c['id']]);
        self::logout();
    }
}
