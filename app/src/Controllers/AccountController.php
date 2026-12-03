<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Csrf;
use GF\Core\Database as DB;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Core\Session;
use GF\Mail\Mailer;
use GF\Modules\Cart;
use GF\Modules\Customers;
use GF\Repositories\Settings;

/**
 * Modulo shop, area cliente /account/: accesso e registrazione, ordini e download, dati e indirizzi,
 * nuova password, eliminazione dell'account. Pagine con sessione: mai in cache, noindex.
 */
final class AccountController
{
    private SiteController $site;

    public function __construct()
    {
        $this->site = new SiteController();
    }

    private function page(string $view, array $data, string $title): Response
    {
        return $this->site->render($view, $data + ['bodyClass' => 'has-shop', 'flash' => Session::flash('account'), 'flashType' => Session::flash('account_type') ?? 'ok',
            'mailReady' => Mailer::configured()], ['title' => $title . ' — ' . Settings::get('site_name'), 'noindex' => true, 'breadcrumbs' => [['Home', '/'], ['Account', '/account/']]], 200, false);
    }

    private function go(string $to, ?string $msg = null, string $type = 'ok'): Response
    {
        if ($msg !== null) {
            Session::flash('account', $msg);
            Session::flash('account_type', $type);
        }
        return Response::redirect($to, 303);
    }

    private function in(string $k, int $max = 190): string
    {
        return is_string($_POST[$k] ?? null) ? mb_substr(trim($_POST[$k]), 0, $max) : '';
    }

    private function email(): string
    {
        $e = mb_strtolower($this->in('email'));
        return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
    }

    public function index(): Response
    {
        Cart::start();
        $me = Customers::current();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check()) {
                return $this->go('/account/', 'Sessione scaduta: riprova.', 'error');
            }
            $action = $this->in('action');
            if ($me && $action === 'logout') {
                Customers::logout();
                return $this->go('/account/', 'Sei uscito dal tuo account.');
            }
            if ($me && $action === 'delete') {
                if (Customers::attempt($me['email'], (string) ($_POST['password'] ?? '')) !== null) {
                    return $this->go('/account/dati/', 'Password non corretta: account non eliminato.', 'error');
                }
                Customers::delete($me);
                return $this->go('/account/', 'Account eliminato. Gli ordini restano registrati per gli obblighi di legge.');
            }
            if (!$me && $action === 'login') {
                $email = $this->email();
                if (!(new RateLimiter(10, 900))->hit('clogin|' . client_ip()) || !(new RateLimiter(5, 900))->hit('clogin|' . $email)) {
                    return $this->go('/account/', 'Troppi tentativi: riprova tra qualche minuto.', 'error');
                }
                $err = Customers::attempt($email, (string) ($_POST['password'] ?? ''));
                return $err ? $this->go('/account/', $err, 'error') : $this->go(($_POST['next'] ?? '') === 'cassa' ? '/cassa/' : '/account/', 'Bentornato!');
            }
            if (!$me && $action === 'register') {
                $email = $this->email();
                $name = strip_tags($this->in('name'));
                $password = (string) ($_POST['password'] ?? '');
                $error = match (true) {
                    !Mailer::configured() => 'La registrazione non è ancora disponibile.',
                    $email === '' || $name === '' => 'Indica nome ed email validi.',
                    !isset($_POST['privacy']) => 'Per registrarti accetta l’informativa privacy.',
                    default => Customers::passwordError($password, $email),
                };
                if ($error) {
                    return $this->go('/account/', $error, 'error');
                }
                if (!(new RateLimiter(5, 3600))->hit('creg|' . client_ip())) {
                    return $this->go('/account/', 'Troppe registrazioni da questa rete: riprova più tardi.', 'error');
                }
                Customers::register($email, $name, $password);
                return $this->go('/account/', 'Ti abbiamo inviato un’email: apri il link per confermare l’indirizzo e attivare l’account.');
            }
            return $this->go('/account/');
        }
        if (!$me) {
            return $this->page('site/account', ['me' => null], 'Il mio account');
        }
        return $this->page('site/account', ['me' => $me, 'orders' => Customers::orders($me), 'downloads' => Customers::downloads($me)], 'Il mio account');
    }

    /** Link di conferma dall'email (arriva da un altro sito: il cookie SameSite=Strict non c'è, la sessione si crea qui). */
    public function verify(string $token): Response
    {
        Cart::start();
        return Customers::verify($token)
            ? $this->go('/account/', 'Indirizzo confermato: benvenuto!')
            : $this->go('/account/', 'Link di conferma non valido o scaduto: registrati di nuovo per riceverne un altro.', 'error');
    }

    public function forgot(): Response
    {
        Cart::start();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check()) {
                return $this->go('/account/password/', 'Sessione scaduta: riprova.', 'error');
            }
            $email = $this->email();
            if ($email !== '' && Mailer::configured() && (new RateLimiter(5, 3600))->hit('creset|' . client_ip())) {
                Customers::requestReset($email);
            }
            return $this->go('/account/', 'Se l’indirizzo è registrato riceverai un’email con il link per la nuova password.');
        }
        return $this->page('site/account-password', ['token' => null], 'Password dimenticata');
    }

    public function reset(string $token): Response
    {
        Cart::start();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check()) {
                return $this->go("/account/password/$token/", 'Sessione scaduta: riprova.', 'error');
            }
            $password = (string) ($_POST['password'] ?? '');
            if ($err = Customers::passwordError($password)) {
                return $this->go("/account/password/$token/", $err, 'error');
            }
            if ($password !== (string) ($_POST['password2'] ?? '')) {
                return $this->go("/account/password/$token/", 'Le due password non coincidono.', 'error');
            }
            return Customers::reset($token, $password)
                ? $this->go('/account/', 'Password aggiornata: sei dentro.')
                : $this->go('/account/password/', 'Link non valido o scaduto: chiedine uno nuovo.', 'error');
        }
        return $this->page('site/account-password', ['token' => $token], 'Nuova password');
    }

    /** Dati personali e indirizzi salvati (usati per compilare la cassa). */
    public function details(): Response
    {
        Cart::start();
        $me = Customers::current();
        if (!$me) {
            return $this->go('/account/');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check()) {
                return $this->go('/account/dati/', 'Sessione scaduta: riprova.', 'error');
            }
            $addr = function (string $p): array {
                $a = [];
                foreach (['name' => 190, 'company' => 190, 'tax_code' => 40, 'address' => 190, 'city' => 100, 'postcode' => 20, 'province' => 40] as $k => $max) {
                    $a[$k] = strip_tags($this->in($p . $k, $max));
                }
                $a['country'] = isset(Cart::COUNTRIES[$this->in($p . 'country')]) ? $this->in($p . 'country') : Cart::storeCountry();
                return $a;
            };
            $name = strip_tags($this->in('name'));
            DB::run('UPDATE gf_customers SET name = ?, phone = ?, billing = ?, shipping = ? WHERE id = ?', [$name !== '' ? $name : $me['name'],
                strip_tags($this->in('phone', 40)) ?: null, json_encode($addr('b_'), JSON_UNESCAPED_UNICODE), json_encode($addr('s_'), JSON_UNESCAPED_UNICODE), $me['id']]);
            return $this->go('/account/dati/', 'Dati salvati.');
        }
        return $this->page('site/account-details', ['me' => $me], 'I miei dati');
    }
}
