<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Auth;
use GF\Core\Csrf;
use GF\Core\Response;
use GF\Core\Router;
use GF\Core\Session;

/** Area riservata /admin: sessione, CSRF su ogni POST, accesso solo con 2FA completata. */
final class Routes
{
    private const PUBLIC = ['/admin/login', '/admin/login/2fa', '/admin/login/configura-2fa'];

    /** Ruolo Autore (modulo authors): solo questi percorsi; i controller verificano poi la proprietà dei contenuti. */
    private const AUTHOR_PATHS = '#^/admin/(contenuti|anteprima)/|^/admin/media$|^/admin/security(/|$)|^/admin/(reauth|logout)$#';

    public static function handle(string $method, string $path): Response
    {
        // Ritorno da Microsoft/Google: navigazione da un altro sito, il cookie SameSite=Strict non arriva.
        // Va servito prima di Session::start, che altrimenti creerebbe una sessione nuova sovrascrivendo il cookie dell'amministratore.
        if ($method === 'GET' && rtrim($path, '/') === '/admin/email/oauth' && \GF\Core\Edition::configurable()) {
            return MailController::bounce();
        }
        Session::start(SITE['session']);
        $path = rtrim($path, '/') ?: '/';

        if ($method === 'POST' && !Csrf::check()) {
            return Response::html('<!doctype html><meta charset="utf-8"><p>Richiesta non valida o sessione scaduta. <a href="' . e($path) . '">Riprova</a>.</p>', 400);
        }
        $public = in_array($path, self::PUBLIC, true);
        $user = Auth::user();
        if (!$public && !$user) {
            return Response::redirect('/admin/login', 303);
        }
        if ($user && $user['must_change_password'] && !in_array($path, ['/admin/security', '/admin/security/password', '/admin/security/codici', '/admin/reauth', '/admin/logout'], true)) {
            return Response::redirect('/admin/security', 303);
        }

        if ($user && $user['role'] === 'author') {
            if ($path === '/admin') {
                return Response::redirect('/admin/contenuti/' . array_key_first(\GF\Repositories\Content::types()), 303);
            }
            if (!$public && !preg_match(self::AUTHOR_PATHS, $path)) {
                return (new DashboardController())->forbiddenPage();
            }
        }

        $auth = new AuthController();
        $dash = new DashboardController();
        $entries = new EntriesController();
        $pages = new PagesController();
        $media = new MediaController();
        $settings = new SettingsController();
        $users = new UsersController();
        $security = new SecurityController();
        $system = new SystemController();

        $r = new Router();
        $r->any('/admin/login', fn () => $auth->login());
        $r->any('/admin/login/2fa', fn () => $auth->twoFactor());
        $r->any('/admin/login/configura-2fa', fn () => $auth->enroll());
        $r->any('/admin/reauth', fn () => $auth->reauth());
        $r->post('/admin/logout', fn () => $auth->logout());

        $r->get('/admin', fn () => $dash->index());
        $r->get('/admin/registro', fn () => $dash->log());
        $r->post('/admin/cache/svuota', fn () => $dash->flushCache());

        $r->get('/admin/contenuti/{type}', fn ($p) => $entries->index($p['type']));
        $r->any('/admin/contenuti/{type}/nuovo', fn ($p) => $entries->edit($p['type'], null));
        $r->any('/admin/contenuti/{type}/{id}', fn ($p) => $entries->edit($p['type'], (int) $p['id']));
        $r->post('/admin/contenuti/{type}/{id}/elimina', fn ($p) => $entries->delete($p['type'], (int) $p['id']));
        $r->post('/admin/contenuti/{type}/{id}/ripristina', fn ($p) => $entries->restore($p['type'], (int) $p['id']));
        $r->get('/admin/anteprima/{type}/{id}', fn ($p) => $entries->preview($p['type'], (int) $p['id']));

        $r->any('/admin/pagine', fn () => $pages->index());
        $r->any('/admin/pagine/{id}', fn ($p) => $pages->edit((int) $p['id']));
        $r->get('/admin/pagine/{id}/anteprima', fn ($p) => $pages->preview((int) $p['id']));
        $r->post('/admin/pagine/{id}/anteprima-builder', fn ($p) => $pages->builderPreview((int) $p['id']));

        $r->any('/admin/media', fn () => $media->index());
        $r->post('/admin/media/{id}', fn ($p) => $media->update((int) $p['id']));
        $r->post('/admin/media/{id}/elimina', fn ($p) => $media->delete((int) $p['id']));

        $r->any('/admin/impostazioni', fn () => $settings->index());
        $r->any('/admin/redirect', fn () => $settings->redirects());

        $r->any('/admin/utenti', fn () => $users->index());
        if (module('authors')) {
            $authors = new AuthorsController();
            $r->any('/admin/autori', fn () => $authors->index());
            $r->any('/admin/autori/{id}', fn ($p) => $authors->edit((int) $p['id']));
        }
        $r->post('/admin/utenti/{id}', fn ($p) => $users->update((int) $p['id']));
        if (module('collaborations')) {
            $collabs = new CollaborationsController();
            $r->any('/admin/collaborazioni', fn () => $collabs->index());
            $r->get('/admin/collaborazioni/esporta', fn () => $collabs->export());
            $r->any('/admin/collaborazioni/{id}', fn ($p) => $collabs->edit((int) $p['id']));
        }
        if (module('supporters')) {
            $supporters = new SupportersController();
            $r->any('/admin/sostenitori', fn () => $supporters->index());
            $r->any('/admin/sostenitori/{id}', fn ($p) => $supporters->edit((int) $p['id']));
        }
        if (module('menu')) {
            $r->any('/admin/menu', fn () => (new MenuController())->index());
        }
        if (module('homesections')) {
            $categories = new CategoriesController();
            $r->any('/admin/categorie', fn () => $categories->index());
            $r->any('/admin/categorie/{id}', fn ($p) => $categories->edit((int) $p['id']));
        }
        foreach (\GF\Modules\Audio::active() as $tax => $t) {
            $audioTerms = new AudioTermsController($tax);
            $r->any('/admin/' . $t['admin'], fn () => $audioTerms->index());
            $r->any('/admin/' . $t['admin'] . '/{id}', fn ($p) => $audioTerms->edit((int) $p['id']));
        }
        if (\GF\Core\Edition::configurable()) {
            $r->any('/admin/moduli', fn () => (new ModulesController())->index());
            $r->any('/admin/aspetto', fn () => (new BrandingController())->index());
            $r->any('/admin/email', fn () => (new MailController())->index());
            $r->get('/admin/email/oauth/fine', fn () => (new MailController())->oauthCallback());
            $r->any('/admin/benvenuto', fn () => (new WelcomeController())->index());
        }
        if (module('shop')) {
            $shop = new ShopController();
            $r->any('/admin/prodotti', fn () => $shop->index());
            $r->any('/admin/prodotti/categorie', fn () => $shop->categories());
            $r->any('/admin/prodotti/categorie/{id}', fn ($p) => $shop->category((int) $p['id']));
            $r->any('/admin/prodotti/{id}', fn ($p) => $shop->edit((int) $p['id']));
            $r->any('/admin/negozio', fn () => $shop->settings());
            $rules = new ShopRulesController();
            $r->any('/admin/negozio/spedizioni', fn () => $rules->shipping());
            $r->any('/admin/negozio/pagamenti', fn () => $rules->payments());
            $r->any('/admin/negozio/email', fn () => $rules->mails());
            $orders = new OrdersController();
            $r->get('/admin/ordini', fn () => $orders->index());
            $r->any('/admin/ordini/{id}', fn ($p) => $orders->show((int) $p['id']));
            $r->any('/admin/coupon', fn () => $rules->coupons());
            $r->any('/admin/coupon/{id}', fn ($p) => $rules->coupon((int) $p['id']));
        }
        if (module('stripe')) {
            $donations = new DonationsController();
            $r->any('/admin/donazioni', fn () => $donations->index());
            $r->post('/admin/donazioni/{id}/rimborso', fn ($p) => $donations->refund((int) $p['id']));
        }

        $r->get('/admin/security', fn () => $security->index());
        $r->post('/admin/security/password', fn () => $security->password());
        $r->post('/admin/security/codici/rigenera', fn () => $security->regenerateCodes());
        $r->get('/admin/security/codici', fn () => $security->showCodes());
        $r->post('/admin/security/2fa/reset', fn () => $security->resetTotp());
        $r->post('/admin/security/token', fn () => $security->createToken());

        $r->get('/admin/sistema', fn () => $system->index());
        $r->post('/admin/sistema/aggiorna', fn () => $system->update());
        $r->get('/admin/sistema/completa', fn () => $system->complete());
        $r->post('/admin/sistema/migrazioni', fn () => $system->migrate());
        $r->post('/admin/sistema/ripristina-versione', fn () => $system->rollback());
        $r->post('/admin/sistema/backup', fn () => $system->backup());
        $r->get('/admin/sistema/backup/scarica', fn () => $system->download());
        $r->post('/admin/sistema/backup/ripristina', fn () => $system->restore());
        $r->post('/admin/sistema/backup/elimina', fn () => $system->deleteBackup());
        $r->post('/admin/security/token/{id}/revoca', fn ($p) => $security->revokeToken((int) $p['id']));

        $m = $r->match($method, $path);
        if (!$m) {
            return (new DashboardController())->notFound();
        }
        $response = $m[0]($m[1]);
        $response->headers['Cache-Control'] = 'no-store';
        $response->headers['X-Robots-Tag'] = 'noindex, nofollow';
        return $response;
    }
}
