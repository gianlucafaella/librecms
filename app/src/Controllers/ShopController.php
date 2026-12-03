<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Audit;
use GF\Core\Csrf;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Core\Session;
use GF\Modules\Cart;
use GF\Modules\Customers;
use GF\Modules\Orders;
use GF\Modules\Payments;
use GF\Modules\Shop;
use GF\Repositories\Settings;

/**
 * Modulo shop, sito pubblico: catalogo /negozio/ (anche per categoria) con viste e filtri in query string
 * (le pagine con query string non passano dalla cache), scheda /prodotto/{slug}/, carrello, cassa e pagina dell'ordine
 * (con sessione: mai in cache).
 */
final class ShopController
{
    private SiteController $site;

    public function __construct()
    {
        $this->site = new SiteController();
    }

    // --- Carrello, cassa, ordine ------------------------------------------------------------------

    /** Aggiunta dalla scheda prodotto: la pagina è in cache, quindi niente token CSRF ma solo richieste dallo stesso sito. */
    public function add(): Response
    {
        if (!same_origin_request()) {
            return new Response('Richiesta non valida.', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        Cart::start();
        $pid = (int) ($_POST['product'] ?? 0);
        $err = Cart::add($pid, Cart::variantFor($pid, is_array($_POST['attr'] ?? null) ? $_POST['attr'] : []), (int) ($_POST['qty'] ?? 1));
        $this->flash($err ?? 'Prodotto aggiunto al carrello.', $err ? 'error' : 'ok');
        return Response::redirect('/carrello/', 303);
    }

    public function cart(): Response
    {
        Cart::start();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::check()) {
                $this->flash('Sessione scaduta: riprova.', 'error');
                return Response::redirect('/carrello/', 303);
            }
            foreach (is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [] as $k => $q) {
                Cart::setQty((string) $k, (int) $q);
            }
            if (is_string($_POST['remove'] ?? null)) {
                Cart::setQty($_POST['remove'], 0);
            }
            if (isset($_POST['coupon_remove'])) {
                unset($_SESSION['coupon']);
            }
            $code = is_string($_POST['coupon'] ?? null) ? trim($_POST['coupon']) : '';
            if ($code !== '') {
                [$c, $err] = Cart::coupon($code, Cart::totals(Cart::items())['subtotal']);
                if ($c) {
                    $_SESSION['coupon'] = $c['code'];
                }
                $this->flash($err ?? 'Codice sconto applicato.', $err ? 'error' : 'ok');
            }
            return Response::redirect('/carrello/', 303);
        }
        $t = Cart::totals(Cart::items(), ['coupon' => $_SESSION['coupon'] ?? '']);
        $items = [];
        foreach ($t['lines'] as $l) { // il carrello in sessione segue disponibilità e prodotti tolti
            $items[$l['key']] = ['p' => (int) $l['product']['id'], 'v' => $l['variant'] ? (int) $l['variant']['id'] : null, 'q' => $l['qty']];
        }
        $_SESSION['cart'] = $items;
        if (!$t['coupon']) {
            unset($_SESSION['coupon']);
        }
        return $this->page('site/cart', ['t' => $t], 'Carrello', '/carrello/');
    }

    public function checkout(): Response
    {
        Cart::start();
        if (!Cart::items()) {
            return Response::redirect('/carrello/', 303);
        }
        $f = $this->form();
        $t = Cart::totals(Cart::items(), ['country' => $f['ship_different'] ? $f['s_country'] : $f['country'], 'rate' => (int) $f['rate'],
            'coupon' => $_SESSION['coupon'] ?? '', 'email' => $f['email']]);
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'order') {
            $errors = Csrf::check() ? $this->validate($f, $t) : ['Sessione scaduta: riprova.'];
            if ($t['notices']) {
                array_push($errors, ...$t['notices']);
                if (!$t['coupon']) {
                    unset($_SESSION['coupon']);
                }
            }
            if (!$t['lines']) {
                return Response::redirect('/carrello/', 303);
            }
            if (!$errors && !(new RateLimiter(10, 3600))->hit('order|' . client_ip())) {
                $errors[] = 'Troppi ordini in poco tempo: riprova più tardi.';
            }
            if (!$errors) {
                $billing = array_intersect_key($f, array_flip(['name', 'company', 'tax_code', 'address', 'city', 'postcode', 'province', 'country']));
                $shipping = !$t['needsShipping'] ? null : ($f['ship_different']
                    ? ['name' => $f['s_name'], 'address' => $f['s_address'], 'city' => $f['s_city'], 'postcode' => $f['s_postcode'], 'province' => $f['s_province'], 'country' => $f['s_country']]
                    : array_intersect_key($billing, array_flip(['name', 'company', 'address', 'city', 'postcode', 'province', 'country'])));
                $order = Orders::create($t, ['email' => $f['email'], 'phone' => $f['phone'], 'billing' => $billing, 'shipping' => $shipping, 'notes' => $f['notes'],
                    'customer_id' => Customers::current()['id'] ?? null,
                    'payment' => $t['total'] > 0 ? $f['payment'] : null]);
                if ($order) {
                    Cart::clear();
                    Audit::log('order.create', $order['number']); // nel registro solo il numero, non i dati personali
                    return $this->startPayment($order);
                }
                $errors[] = 'Alcuni prodotti non hanno più la quantità richiesta: torna al carrello e controlla le quantità.';
            }
        }
        return $this->page('site/checkout', ['t' => $t, 'f' => $f, 'errors' => $errors, 'methods' => Payments::methods(), 'me' => Customers::current()], 'Cassa', '/cassa/');
    }

    /** Dopo l'ordine (o con «Paga ora»): pagina del gateway, oppure pagina dell'ordine (bonifico, errore del gateway). */
    private function startPayment(array $o): Response
    {
        $to = Payments::start($o);
        return Response::redirect($to ?: '/ordine/' . $o['token'] . '/' . ($to === null ? '?pagamento=errore' : ''), 303);
    }

    /** Nuovo tentativo di pagamento online per un ordine ancora in attesa (pagina dell'ordine, senza sessione). */
    public function pay(string $token): Response
    {
        $o = Orders::byToken($token);
        if (!$o) {
            return $this->site->notFound();
        }
        if (!same_origin_request() || !(new RateLimiter(10, 3600))->hit('pay|' . client_ip())) {
            return new Response('Richiesta non valida o troppi tentativi: riprova più tardi.', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        if ($o['status'] !== 'pending' || !in_array($o['payment_method'], ['stripe', 'paypal'], true) || !isset(Payments::methods()[$o['payment_method']])) {
            return Response::redirect('/ordine/' . $o['token'] . '/', 303);
        }
        return $this->startPayment($o);
    }

    /** Ritorno da PayPal dopo l'approvazione (?token=ID ordine PayPal): cattura subito il pagamento. */
    public function paypalReturn(string $token): Response
    {
        $o = Orders::byToken($token);
        if (!$o) {
            return $this->site->notFound();
        }
        if (($_GET['token'] ?? null) === $o['payment_ref']) {
            Payments::paypalCapture($o);
        }
        return Response::redirect('/ordine/' . $o['token'] . '/?pagamento=ok', 303);
    }

    /** Download di un prodotto digitale acquistato: link casuale, solo ordini pagati, con scadenza e limite di download. */
    public function download(string $token): Response
    {
        $d = preg_match('/^[a-f0-9]{64}$/', $token)
            ? \GF\Core\Database::one('SELECT d.*, o.status FROM gf_order_downloads d JOIN gf_orders o ON o.id = d.order_id WHERE d.token = ?', [$token]) : null;
        if (!$d) {
            return $this->site->notFound();
        }
        $path = STORAGE_PATH . '/shop-files/' . $d['file_path'];
        $error = match (true) {
            !in_array($d['status'], ['processing', 'shipped', 'completed'], true) => 'Il download non è disponibile per questo ordine.',
            $d['expires_at'] !== null && strtotime($d['expires_at']) < time() => 'Il link di download è scaduto: contatta il negozio.',
            !preg_match('/^[a-f0-9]{32}\.[a-z0-9]+$/', $d['file_path']) || !is_file($path) => 'Il file non è più disponibile: contatta il negozio.',
            // conteggio atomico: due richieste contemporanee non superano il limite
            !\GF\Core\Database::run('UPDATE gf_order_downloads SET downloads = downloads + 1 WHERE id = ? AND (max_downloads IS NULL OR downloads < max_downloads)', [$d['id']])
                => 'Hai raggiunto il numero massimo di download per questo acquisto.',
            default => null,
        };
        if ($error) {
            return new Response($error, 410, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
        }
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $d['file_name']) ?: 'download';
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($d['file_name']));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex');
        readfile($path);
        exit;
    }

    public function stripeWebhook(): Response
    {
        $code = Payments::stripeWebhook((string) file_get_contents('php://input'), (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''));
        return new Response($code === 200 ? 'ok' : 'firma non valida', $code, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function paypalWebhook(): Response
    {
        $code = Payments::paypalWebhook((string) file_get_contents('php://input'), $_SERVER);
        return new Response($code === 200 ? 'ok' : 'firma non valida', $code, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** Pagina pubblica dell'ordine: raggiungibile solo con il token casuale del link. */
    public function order(string $token): Response
    {
        $o = Orders::byToken($token);
        if (!$o) {
            return $this->site->notFound();
        }
        if ($o['status'] === 'pending' && $o['payment_method'] === 'stripe') {
            Payments::stripeSync($o);
            $o = Orders::byToken($token);
        }
        return $this->site->render('site/order', ['o' => $o, 'items' => Orders::items((int) $o['id']), 'downloads' => Orders::downloads((int) $o['id']), 'bodyClass' => 'has-shop',
            'canPay' => $o['status'] === 'pending' && isset(Payments::methods()[(string) $o['payment_method']]) && $o['payment_method'] !== 'bank',
            'notice' => is_string($_GET['pagamento'] ?? null) ? $_GET['pagamento'] : ''],
            ['title' => 'Ordine ' . $o['number'] . ' — ' . Settings::get('site_name'), 'noindex' => true], 200, false);
    }

    private function flash(string $msg, string $type): void
    {
        Session::flash('cart', $msg);
        Session::flash('cart_type', $type);
    }

    private function page(string $view, array $data, string $title, string $url): Response
    {
        return $this->site->render($view, $data + ['bodyClass' => 'has-shop', 'flash' => Session::flash('cart'), 'flashType' => Session::flash('cart_type') ?? 'ok'], [
            'title' => $title . ' — ' . Settings::get('site_name'), 'noindex' => true, 'breadcrumbs' => [['Home', '/'], ['Negozio', '/negozio/'], [$title, $url]],
        ], 200, false);
    }

    /** Dati della cassa (dal POST o predefiniti). */
    private function form(): array
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($me = Customers::current())) { // cliente connesso: dati e indirizzi salvati
            $b = json_data($me['billing']) ?: [];
            $s = json_data($me['shipping']) ?: [];
            $_POST = ['email' => $me['email'], 'phone' => (string) $me['phone'], 'name' => $b['name'] ?? $me['name']]
                + array_map('strval', array_intersect_key($b, array_flip(['company', 'tax_code', 'address', 'city', 'postcode', 'province', 'country'])))
                + (($s['address'] ?? '') !== '' && ($s['address'] ?? '') !== ($b['address'] ?? '') ? ['ship_different' => '1'] + array_combine(
                    array_map(fn ($k) => "s_$k", ['name', 'address', 'city', 'postcode', 'province', 'country']),
                    array_map(fn ($k) => (string) ($s[$k] ?? ''), ['name', 'address', 'city', 'postcode', 'province', 'country'])) : []);
        }
        $in = fn (string $k, int $max = 190) => is_string($_POST[$k] ?? null) ? mb_substr(trim(strip_tags($_POST[$k])), 0, $max) : '';
        $country = fn (string $k) => isset(Cart::COUNTRIES[$in($k)]) ? $in($k) : Cart::storeCountry();
        return ['email' => $in('email'), 'phone' => $in('phone', 40), 'name' => $in('name'), 'company' => $in('company'), 'tax_code' => $in('tax_code', 40),
            'address' => $in('address'), 'city' => $in('city', 100), 'postcode' => $in('postcode', 20), 'province' => $in('province', 40), 'country' => $country('country'),
            'ship_different' => isset($_POST['ship_different']), 's_name' => $in('s_name'), 's_address' => $in('s_address'), 's_city' => $in('s_city', 100),
            's_postcode' => $in('s_postcode', 20), 's_province' => $in('s_province', 40), 's_country' => $country('s_country'),
            'notes' => $in('notes', 1000), 'rate' => $in('rate', 10), 'terms' => isset($_POST['terms']),
            'payment' => isset(Payments::methods()[$in('payment', 10)]) ? $in('payment', 10) : (string) array_key_first(Payments::methods())];
    }

    private function validate(array $f, array $t): array
    {
        $e = [];
        if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
            $e[] = 'Indica un indirizzo email valido.';
        }
        if ($f['name'] === '') {
            $e[] = 'Indica nome e cognome.';
        }
        if ($t['needsShipping'] && ($f['address'] === '' || $f['city'] === '' || $f['postcode'] === '')) {
            $e[] = 'Completa l’indirizzo (via, città, CAP).';
        }
        if ($t['needsShipping'] && $f['ship_different'] && ($f['s_name'] === '' || $f['s_address'] === '' || $f['s_city'] === '' || $f['s_postcode'] === '')) {
            $e[] = 'Completa l’indirizzo di spedizione.';
        }
        if ($t['needsShipping'] && !$t['rate']) {
            $e[] = 'Nessuna spedizione disponibile per il paese scelto.';
        }
        if ($t['total'] > 0 && $f['payment'] === '') {
            $e[] = 'Il negozio non ha ancora attivato i pagamenti: riprova più tardi o contattaci.';
        }
        if (!$f['terms']) {
            $e[] = 'Per procedere accetta le condizioni di vendita e l’informativa privacy.';
        }
        return $e;
    }

    public function catalog(?string $catSlug = null): Response
    {
        $cat = null;
        if ($catSlug !== null && !($cat = Shop::category($catSlug))) {
            return $this->site->notFound();
        }
        $in = fn (string $k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $facets = Shop::facets();
        $sel = [];
        foreach (is_array($_GET['f'] ?? null) ? $_GET['f'] : [] as $name => $vals) {
            $vals = isset($facets[$name]) ? array_values(array_intersect($facets[$name], array_filter((array) $vals, 'is_string'))) : [];
            if ($vals) {
                $sel[$name] = $vals;
            }
        }
        $view = isset(Shop::VIEWS[$in('vista')]) ? $in('vista') : '';
        $sort = isset(Shop::SORTS[$in('ordina')]) ? $in('ordina') : '';
        $page = max(1, (int) $in('pagina'));
        $per = max(4, min(60, (int) (Settings::get('shop_per_page') ?: 12)));
        $min = Shop::cents($in('min'));
        $max = Shop::cents($in('max'));
        $q = mb_substr($in('cerca'), 0, 100);
        $res = Shop::catalog(array_filter(['cat' => $cat ? (int) $cat['id'] : null, 'min' => $min, 'max' => $max, 'attrs' => $sel,
            'stock' => $in('disponibili') === '1', 'q' => $q, 'sort' => $sort, 'page' => $page, 'per' => $per], fn ($v) => $v !== null));
        $query = array_filter(['cerca' => $q, 'min' => $min === null ? '' : $in('min'), 'max' => $max === null ? '' : $in('max'), 'f' => $sel,
            'disponibili' => $in('disponibili') === '1' ? '1' : '', 'ordina' => $sort, 'vista' => $view], fn ($v) => $v !== '' && $v !== []);
        $base = $cat ? '/negozio/categoria/' . $cat['slug'] . '/' : '/negozio/';
        $title = $cat ? $cat['name'] : 'Negozio';
        $crumbs = [['Home', '/'], ['Negozio', '/negozio/']];
        if ($cat) {
            $crumbs[] = [$cat['name'], $base];
        }
        return $this->site->render('site/shop', [
            'products' => $res['rows'], 'total' => $res['total'], 'page' => $page, 'pages' => (int) ceil($res['total'] / $per),
            'display' => $view ?: ((string) Settings::get('shop_view') ?: 'grid'), 'sort' => $sort, 'query' => $query, 'base' => $base,
            'facets' => $facets, 'sel' => $sel, 'categories' => Shop::categories(), 'cat' => $cat, 'title' => $title, 'range' => Shop::priceRange(),
            'bodyClass' => 'has-shop',
        ], [
            'title' => $title . ' — ' . Settings::get('site_name'),
            'description' => $cat && $cat['description'] ? excerpt((string) $cat['description']) : 'Il negozio di ' . Settings::get('site_name') . '.',
            'canonical' => $base, 'noindex' => $query !== [] || $page > 1, 'breadcrumbs' => $crumbs,
        ]);
    }

    public function product(string $slug): Response
    {
        $p = Shop::product($slug);
        if (!$p) {
            return $this->site->notFound();
        }
        $variants = $p['has_variants'] ? Shop::variants((int) $p['id']) : [];
        $images = Shop::images($p);
        $cats = Shop::productCategories((int) $p['id']);
        $url = Shop::url($p);
        $amount = fn (int $c) => number_format($c / 100, 2, '.', '');
        $availability = 'https://schema.org/' . match (Shop::stockLabel($p)[0]) { 'out' => 'OutOfStock', 'backorder' => 'BackOrder', default => 'InStock' };
        $offer = $variants
            ? ['@type' => 'AggregateOffer', 'lowPrice' => $amount((int) $p['price_min']), 'highPrice' => $amount((int) $p['price_max']), 'offerCount' => count($variants), 'availability' => $availability]
            : ['@type' => 'Offer', 'price' => $amount(Shop::itemPrice($p)[0]), 'availability' => $availability, 'url' => url($url)];
        $crumbs = [['Home', '/'], ['Negozio', '/negozio/']];
        if ($cats) {
            $crumbs[] = [$cats[0]['name'], '/negozio/categoria/' . $cats[0]['slug'] . '/'];
        }
        $crumbs[] = [$p['name'], $url];
        $desc = excerpt((string) ($p['excerpt'] ?: $p['body']));
        return $this->site->render('site/product', [
            'p' => $p, 'variants' => $variants, 'images' => $images, 'categories' => $cats, 'attrs' => json_data($p['attributes']),
            'related' => Shop::related($p), 'bodyClass' => 'has-shop',
        ], [
            'title' => $p['name'] . ' — ' . Settings::get('site_name'),
            'description' => $desc ?: $p['name'],
            'canonical' => $url, 'image' => $images ? '/media/' . $images[0]['path'] : null, 'breadcrumbs' => $crumbs,
            'jsonld' => [array_filter(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'], 'description' => $desc,
                'image' => array_map(fn ($i) => url('/media/' . $i['path']), $images), 'offers' => $offer + ['priceCurrency' => Shop::currency()]])],
        ]);
    }
}
