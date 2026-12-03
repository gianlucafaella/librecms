<?php
declare(strict_types=1);

namespace GF\Core;

use GF\Controllers\InstallController;
use GF\Controllers\SeoController;
use GF\Controllers\SiteController;
use GF\Repositories\Content;

final class App
{
    public function run(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = '/' . ltrim(rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/');

        $response = $this->handle($method, $path);
        $this->securityHeaders($response);
        $response->send();
    }

    public function handle(string $method, string $path): Response
    {
        // Sonda usata dall'installer per verificare che l'URL rewriting funzioni.
        if ($path === '/__gf/rewrite-check') {
            return Response::text('gf-rewrite-ok', 'text/plain', false);
        }

        if (!Config::isInstalled()) {
            if (str_starts_with($path, '/install')) {
                return (new InstallController())->handle($method, $path);
            }
            return Response::redirect('/install/');
        }

        Config::loadFile(CONFIG_PATH . '/config.php');
        date_default_timezone_set((string) Config::get('app.timezone', 'Europe/Rome'));
        if ($r = self::forceHttps($path) ?? self::canonicalHost($method, $path)) {
            return $r;
        }

        // Dopo l'installazione l'installer è bloccato definitivamente.
        if (str_starts_with($path, '/install')) {
            return (new SiteController())->notFound();
        }

        // Manutenzione durante gli aggiornamenti: il sito pubblico e l'API rispondono 503, l'area /admin resta accessibile.
        if (is_file(STORAGE_PATH . '/maintenance.flag') && $path !== '/admin' && !str_starts_with($path, '/admin/')) {
            return new Response('<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Manutenzione</title>'
                . '<body><p>Sito in aggiornamento, torna tra qualche minuto.</p></body></html>',
                503, ['Content-Type' => 'text/html; charset=utf-8', 'Retry-After' => '300']);
        }

        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            return \GF\Controllers\Admin\Routes::handle($method, $path);
        }

        if ($path === '/api' || str_starts_with($path, '/api/')) {
            return (new \GF\Controllers\Api\ApiController())->handle($method, rtrim($path, '/'));
        }

        // Pagine pubbliche servite dalla cache per i visitatori anonimi.
        // Solo URL senza query string, per evitare cache poisoning con parametri arbitrari.
        $anonymous = !isset($_COOKIE[SITE['session']]) && ($_SERVER['QUERY_STRING'] ?? '') === '';
        $cacheKey = $path;
        if ($method === 'GET' && $anonymous && ($hit = Cache::get($cacheKey))) {
            $r = new Response($hit['body'], $hit['status'], $hit['headers'] + ['X-GF-Cache' => 'HIT']);
            return $r;
        }

        $response = $this->dispatch($method, $path);

        if ($response->cacheable && $method === 'GET' && $anonymous && Config::get('cache.enabled', true)) {
            Cache::put($cacheKey, $response);
            $response->headers['X-GF-Cache'] = 'MISS';
        }
        return $response;
    }

    private function dispatch(string $method, string $path): Response
    {
        if ($r = Content::redirect(rtrim($path, '/') . '/') ?? Content::redirect($path)) {
            Database::run('UPDATE gf_redirects SET hits = hits + 1 WHERE id = ?', [$r['id']]);
            return (int) $r['code'] === 410
                ? (new SiteController())->gone()
                : Response::redirect((string) $r['target'], (int) $r['code']);
        }

        // URL canonici con slash finale come in WordPress (esclusi file e aree riservate).
        $last = basename($path);
        if (in_array($method, ['GET', 'HEAD'], true) && $path !== '/' && !str_ends_with($path, '/') && !str_contains($last, '.')
            && !preg_match('#^/(admin|api|stripe)(/|$)#', $path)) {
            $qs = $_SERVER['QUERY_STRING'] ?? '';
            return Response::redirect(encode_path($path) . '/' . ($qs !== '' ? '?' . $qs : ''), 301);
        }

        $router = new Router();
        $site = new SiteController();
        $seo = new SeoController();

        $router->get('/', [$site, 'home']);
        $router->get('/sitemap.xml', [$seo, 'sitemap']);
        $router->get('/robots.txt', [$seo, 'robots']);
        $router->get('/feed', [$seo, 'feed']);
        if (module('podcast') && isset(Content::types()['podcast'])) {
            $router->get('/' . Content::types()['podcast']['base'] . '/feed.xml', fn () => Response::text(\GF\Modules\Podcast::feed(), 'application/rss+xml'));
        }
        foreach (Content::types() as $type => $t) {
            $router->get('/' . $t['base'] . '/{slug}', fn (array $p) => $site->entry($type, $p['slug']));
            if (module('pdf')) {
                $router->get('/' . $t['base'] . '/{slug}/pdf', fn (array $p) => $site->pdf($type, $p['slug']));
            }
        }
        if (module('podcast') && Edition::configurable()) {
            $router->get('/serie/{slug}', fn (array $p) => $site->audioTerm('series', $p['slug']));
        }
        if (module('music')) {
            $router->get('/artisti', fn () => $site->artists());
            $router->get('/artisti/{slug}', fn (array $p) => $site->audioTerm('artist', $p['slug']));
        }
        if (Edition::configurable()) {
            $router->get('/brand.css', fn () => new Response(\GF\Services\Branding::css(), 200, ['Content-Type' => 'text/css; charset=utf-8', 'Cache-Control' => 'public, max-age=31536000, immutable']));
            $router->get('/cerca', fn () => $site->search());
        }
        $router->get('/category/{slug}', fn (array $p) => $site->category($p['slug']));
        if (module('homesections')) {
            $router->get('/tag/{slug}', fn (array $p) => $site->category($p['slug'], 'tag'));
        }
        if (module('authors')) {
            $router->get('/autori/{slug}', fn (array $p) => $site->author($p['slug']));
        }
        if (module('stripe')) {
            $stripe = new \GF\Controllers\StripeController();
            $router->post('/stripe/dona', fn () => $stripe->donate());
            $router->post('/stripe/webhook', fn () => $stripe->webhook());
            $router->get('/conferma-donazione', fn () => $site->donationResult('conferma-donazione'));
            $router->get('/donazione-fallita', fn () => $site->donationResult('donazione-fallita'));
        }
        if (module('supporters')) {
            $router->get('/sostenitori', fn () => $site->supporters());
            $router->get('/sostenitori/{slug}', fn (array $p) => $site->supporter($p['slug']));
        }
        if (module('collaborations')) {
            $router->post('/collabora/invia', fn () => (new \GF\Controllers\CollaborationsController())->submit());
        }
        if (module('shop')) {
            $shop = new \GF\Controllers\ShopController();
            $router->get('/negozio', fn () => $shop->catalog());
            $router->get('/negozio/categoria/{slug}', fn (array $p) => $shop->catalog($p['slug']));
            $router->get('/prodotto/{slug}', fn (array $p) => $shop->product($p['slug']));
            $router->any('/carrello', fn () => $shop->cart());
            $router->post('/carrello/aggiungi', fn () => $shop->add());
            $router->any('/cassa', fn () => $shop->checkout());
            $router->get('/ordine/{token}', fn (array $p) => $shop->order($p['token']));
            $router->post('/ordine/{token}/paga', fn (array $p) => $shop->pay($p['token']));
            $router->get('/ordine/{token}/paypal', fn (array $p) => $shop->paypalReturn($p['token']));
            $account = new \GF\Controllers\AccountController();
            $router->any('/account', fn () => $account->index());
            $router->get('/account/conferma/{token}', fn (array $p) => $account->verify($p['token']));
            $router->any('/account/password', fn () => $account->forgot());
            $router->any('/account/password/{token}', fn (array $p) => $account->reset($p['token']));
            $router->any('/account/dati', fn () => $account->details());
            $router->get('/download/{token}', fn (array $p) => $shop->download($p['token']));
            $router->post('/negozio/webhook/stripe', fn () => $shop->stripeWebhook());
            $router->post('/negozio/webhook/paypal', fn () => $shop->paypalWebhook());
        }
        $router->get('/{slug}', fn (array $p) => $site->page($p['slug']));

        $match = $router->match($method, $path);
        if ($match === false) {
            return new Response('Metodo non consentito', 405, ['Allow' => 'GET, HEAD', 'Content-Type' => 'text/plain; charset=utf-8']);
        }
        if ($match === null) {
            return $site->notFound();
        }
        [$handler, $params] = $match;
        return $handler($params);
    }

    /** Sito configurato in HTTPS ma richiesta in HTTP: 301 verso l'URL configurato (mai verso l'Host inviato dal client). */
    public static function forceHttps(string $path): ?Response
    {
        if (!str_starts_with((string) Config::get('app.url', ''), 'https://') || is_https()) {
            return null;
        }
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        return Response::redirect(url(encode_path($path)) . ($qs !== '' ? '?' . $qs : ''), 301);
    }

    /**
     * Stesso sito con e senza «www.» (es. culturasommersa.it e www.culturasommersa.it): 301 verso l'host dell'URL
     * configurato, come faceva WordPress. Solo GET/HEAD e solo tra le due varianti dell'host configurato.
     */
    public static function canonicalHost(string $method, string $path): ?Response
    {
        $want = strtolower((string) parse_url((string) Config::get('app.url', ''), PHP_URL_HOST));
        $got = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($want === '' || $got === $want || !in_array($method, ['GET', 'HEAD'], true) || ($got !== "www.$want" && "www.$got" !== $want)) {
            return null;
        }
        $qs = $_SERVER['QUERY_STRING'] ?? '';
        return Response::redirect(url(encode_path($path)) . ($qs !== '' ? '?' . $qs : ''), 301);
    }

    private function securityHeaders(Response $r): void
    {
        $r->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'DENY',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
            'X-Robots-Tag' => 'noai, noimageai',
        ];
        if (module('embeds')) { // contenuti esterni caricati solo dopo il clic del visitatore
            $r->headers['Content-Security-Policy'] .= '; frame-src ' . implode(' ', \GF\Modules\Embeds::FRAME_HOSTS);
        }
        if (module('podcast') || module('music')) { // audio di episodi e brani anche da hosting esterni
            $r->headers['Content-Security-Policy'] .= "; media-src 'self' https:";
        }
        if (is_https()) {
            $r->headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
    }
}
