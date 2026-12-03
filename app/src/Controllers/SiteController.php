<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Core\View;
use GF\Modules\Audio;
use GF\Modules\Authors;
use GF\Modules\Embeds;
use GF\Modules\Footnotes;
use GF\Modules\HomeSections;
use GF\Modules\Pdf;
use GF\Modules\Supporters;
use GF\Core\RateLimiter;
use GF\Repositories\Content;
use GF\Repositories\Settings;

final class SiteController
{
    private const PER_PAGE = 12;

    /** Dati comuni del layout + metadati SEO. */
    public function render(string $view, array $data, array $seo, int $status = 200, bool $cacheable = true): Response
    {
        $site = Settings::all();
        $seo += [
            'title' => $site['site_name'] ?? '',
            'description' => $site['default_description'] ?? '',
            'canonical' => null,
            'type' => 'website',
            'image' => null,
            'noindex' => false,
            'jsonld' => [],
            'breadcrumbs' => [],
            'preview' => false,
        ];
        if ($seo['preview']) {
            $seo['noindex'] = true;
        }
        if ($seo['breadcrumbs']) {
            $seo['jsonld'][] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn ($b, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $b[0], 'item' => url($b[1])], $seo['breadcrumbs'], array_keys($seo['breadcrumbs'])),
            ];
        }
        $html = View::partial($view, $data + ['site' => $site]);
        $html = View::partial('layouts/document', [
            'site' => $site,
            'seo' => $seo,
            'menu' => Content::menu(),
            'nav' => module('menu') ? \GF\Modules\Menu::items() : null,
            'body' => $html,
            'bodyClass' => $data['bodyClass'] ?? '',
        ]);
        return Response::html($html, $status, $cacheable && $status === 200);
    }

    private function person(array $site): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => $site['site_name'] ?? SITE['name'],
            'url' => url('/'),
            'jobTitle' => 'IT Systems Manager',
            'sameAs' => array_column(json_data($site['socials'] ?? null), 'url'),
        ];
    }

    public function home(array $p = [], ?array $page = null, bool $preview = false): Response
    {
        $page ??= Content::page('home');
        $site = Settings::all();
        $data = json_data($page['data'] ?? null);
        $profile = json_data(Content::page('profilo')['data'] ?? null);
        $edition = \GF\Core\Edition::current();
        $audio = $edition === 'podcast' ? [
            'series' => module('podcast') ? Audio::all('series') : [],
            'episodes' => module('podcast') ? Content::entries('podcast', 12) : [],
            'songs' => module('music') ? Content::entries('song', 12) : [],
            'artists' => module('music') ? Audio::all('artist') : [],
        ] : [];
        return $this->render($edition ? 'site/home-' . $edition : 'site/home', $audio + [
            'd' => $data,
            'profile' => $profile,
            'portfolio' => Content::entries('portfolio', 6, 0, true),
            'projects' => Content::entries('project', 4, 0, true),
            'posts' => Content::entries('post', 3),
            'counts' => ['portfolio' => Content::count('portfolio'), 'project' => Content::count('project'), 'post' => Content::count('post')],
            'sections' => module('homesections') ? HomeSections::build() : [],
            'bodyClass' => 'is-home',
        ], [
            'title' => ($site['site_name'] ?? '') . (empty($site['tagline']) ? '' : ' — ' . $site['tagline']),
            'description' => $page['seo_description'] ?: ($site['default_description'] ?? ''),
            'canonical' => '/',
            'jsonld' => [$this->person($site), ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $site['site_name'] ?? '', 'url' => url('/')]],
            'preview' => $preview,
        ], 200, !$preview);
    }

    public function page(string $slug): Response
    {
        if ($slug === 'home' || !($page = Content::page($slug))) {
            return $this->notFound();
        }
        return $this->renderPage($page);
    }

    /** Rendering di una pagina (anche in anteprima, per bozze dal CMS). */
    public function renderPage(array $page, bool $preview = false, array $extra = [], int $status = 200): Response
    {
        if ($page['template'] === 'home') {
            return $this->home([], $page, $preview);
        }
        $slug = $page['slug'];
        $data = json_data($page['data']);
        $seo = [
            'title' => ($page['seo_title'] ?: $page['title']) . ' — ' . Settings::get('site_name'),
            'description' => $page['seo_description'] ?: excerpt((string) ($data['intro'] ?? $page['body'] ?? '')),
            'canonical' => $page['canonical'] ?: '/' . $slug . '/',
            'noindex' => (bool) $page['noindex'],
            'breadcrumbs' => [['Home', '/'], [$page['title'], '/' . $slug . '/']],
            'preview' => $preview,
        ];
        if (module('embeds') && !empty($page['body'])) {
            $page['body'] = Embeds::render((string) $page['body']);
        }
        $view = ['page' => $page, 'd' => $data] + $extra;
        if ($page['template'] === 'page' && ($data['mode'] ?? '') === 'builder' && \GF\Core\Edition::configurable()) {
            $view['builderHtml'] = \GF\Builder\Builder::render(is_array($data['builder'] ?? null) ? $data['builder'] : []);
            $view['bodyClass'] = 'has-builder';
            $seo['description'] = $page['seo_description'] ?: excerpt($view['builderHtml']);
        }
        // Pagina con il form collaborazioni: il token del form ha una scadenza, quindi niente cache.
        $cacheable = !$preview && !(module('collaborations') && $slug === 'collabora');

        $template = $page['template'];
        if (str_starts_with($template, 'archive:')) {
            $type = substr($template, 8);
            if (!isset(Content::types()[$type])) {
                return $this->notFound(); // tipo di un modulo spento: la pagina resta salvata ma non è pubblica
            }
            $current = max(1, (int) ($_GET['pagina'] ?? 1));
            $total = Content::count($type);
            $view += [
                'type' => $type,
                'entries' => Content::entries($type, self::PER_PAGE, ($current - 1) * self::PER_PAGE),
                'pagination' => ['current' => $current, 'pages' => (int) ceil($total / self::PER_PAGE), 'base' => '/' . $slug . '/'],
            ];
            if ($current > 1) {
                $seo['canonical'] .= '?pagina=' . $current;
            }
            $template = 'archive';
        }
        if ($template === 'profile') {
            $seo['jsonld'][] = $this->person(Settings::all());
        }
        return $this->render('site/' . $template, $view, $seo, $status, $cacheable);
    }

    public function entry(string $type, string $slug): Response
    {
        $entry = Content::entry($type, $slug);
        return $entry ? $this->renderEntry($entry) : $this->notFound();
    }

    public function renderEntry(array $entry, bool $preview = false): Response
    {
        $type = $entry['type'];
        $t = Content::types()[$type];
        $url = Content::entryUrl($entry);
        $description = $entry['seo_description'] ?: ($entry['excerpt'] ?: excerpt((string) $entry['body']));
        $authors = module('authors') ? Authors::forEntry((int) $entry['id']) : [];
        $jsonld = [[
            '@context' => 'https://schema.org',
            '@type' => $type === 'post' ? 'BlogPosting' : 'CreativeWork',
            'headline' => $entry['title'],
            'description' => $description,
            'datePublished' => date('c', strtotime($entry['published_at'])),
            'dateModified' => date('c', strtotime($entry['updated_at'])),
            'author' => $authors ? array_map([Authors::class, 'person'], $authors) : ['@type' => 'Person', 'name' => Settings::get('site_name')],
            'mainEntityOfPage' => url($url),
        ] + ($entry['cover_path'] ? ['image' => url('/media/' . $entry['cover_path'])] : [])];

        if (module('embeds')) {
            $entry['body'] = Embeds::render((string) $entry['body']);
        }
        if (module('footnotes')) {
            $entry['body'] = Footnotes::render((string) $entry['body'], json_data($entry['data']));
        }
        [$prev, $next] = Content::neighbours($entry);
        $related = array_values(array_filter(Content::entries($type, 4), fn ($e) => $e['id'] !== $entry['id']));
        // LibreCMS: episodi e brani hanno una pagina con player, coda e collegamenti a serie e artisti.
        $audio = \GF\Core\Edition::configurable() && in_array($type, ['podcast', 'song'], true);
        $audioTax = $type === 'song' ? 'artist' : 'series';
        return $this->render($audio ? 'site/entry-audio' : 'site/entry', [
            'track' => $audio ? (Audio::tracks([$entry])[(int) $entry['id']] ?? null) : null,
            'audioTerms' => $audio ? (Audio::termsFor([(int) $entry['id']], $audioTax)[(int) $entry['id']] ?? []) : [],
            'audioTax' => $audioTax,
            'relatedTracks' => $audio ? Audio::tracks($related) : [],
            'entry' => $entry,
            'authors' => $authors,
            'supporters' => module('supporters') ? Supporters::forEntry((int) $entry['id']) : [],
            'd' => json_data($entry['data']),
            'terms' => Content::terms((int) $entry['id']),
            'typeInfo' => $t,
            'prev' => $prev,
            'next' => $next,
            'related' => $related,
        ], [
            'title' => ($entry['seo_title'] ?: $entry['title']) . ' — ' . Settings::get('site_name'),
            'description' => $description,
            'canonical' => $entry['canonical'] ?: $url,
            'type' => 'article',
            'image' => $entry['cover_path'] ? '/media/' . $entry['cover_path'] : null,
            'noindex' => (bool) $entry['noindex'],
            'jsonld' => $jsonld,
            'breadcrumbs' => [['Home', '/'], [$t['plural'], '/' . $t['base'] . '/'], [$entry['title'], $url]],
            'preview' => $preview,
        ], 200, !$preview);
    }

    /** Modulo authors: pagina pubblica dell'autore con biografia e contenuti firmati. */
    /** Modulo pdf: download del contenuto pubblicato in PDF (generato una volta, poi dalla cache). */
    public function pdf(string $type, string $slug): Response
    {
        $entry = Content::entry($type, $slug);
        if (!$entry) {
            return $this->notFound();
        }
        $authors = module('authors') ? Authors::forEntry((int) $entry['id']) : [];
        if (!(new RateLimiter(30, 600))->hit('pdf|' . client_ip())) {
            return new Response('Troppe richieste, riprova tra qualche minuto.', 429, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => '600']);
        }
        return new Response(Pdf::forEntry($entry, $authors), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $entry['slug'] . '.pdf"',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** Modulo stripe: pagine di ritorno da Checkout (la pagina del CMS se esiste, altrimenti un messaggio). */
    public function donationResult(string $slug): Response
    {
        if ($page = Content::page($slug)) {
            return $this->renderPage($page);
        }
        $ok = $slug === 'conferma-donazione';
        $page = ['title' => $ok ? 'Grazie per il tuo sostegno' : 'Donazione non completata',
            'body' => $ok ? '<p>La donazione è stata ricevuta. Riceverai la ricevuta di Stripe via email.</p>'
                : '<p>Il pagamento è stato annullato e non ti è stato addebitato nulla. <a href="/sostienici/">Riprova</a>.</p>'];
        return $this->render('site/page', ['page' => $page, 'd' => []], ['title' => $page['title'] . ' — ' . Settings::get('site_name'), 'description' => '', 'noindex' => true], 200, false);
    }

    public function author(string $slug): Response
    {
        $a = Authors::bySlug($slug);
        if (!$a) {
            return $this->notFound();
        }
        $url = '/autori/' . $a['slug'] . '/';
        return $this->render('site/author', ['author' => $a, 'entries' => Authors::publishedEntries((int) $a['id'])], [
            'title' => $a['name'] . ' — ' . Settings::get('site_name'),
            'description' => excerpt((string) $a['bio']) ?: 'Contenuti di ' . $a['name'],
            'canonical' => $url,
            'type' => 'profile',
            'jsonld' => [['@context' => 'https://schema.org'] + Authors::person($a)],
            'breadcrumbs' => [['Home', '/'], ['Autori', '/autori/'], [$a['name'], $url]],
        ]);
    }

    /** Modulo supporters: elenco e pagina del sostenitore. */
    public function supporters(): Response
    {
        return $this->render('site/supporters', ['supporters' => Supporters::visible(), 'donors' => Supporters::donors()], [
            'title' => 'Sostenitori — ' . Settings::get('site_name'), 'description' => 'Chi sostiene ' . Settings::get('site_name') . '.',
            'canonical' => '/sostenitori/', 'breadcrumbs' => [['Home', '/'], ['Sostenitori', '/sostenitori/']],
        ]);
    }

    public function supporter(string $slug): Response
    {
        $s = Supporters::bySlug($slug);
        if (!$s) {
            return $this->notFound();
        }
        $url = '/sostenitori/' . $s['slug'] . '/';
        return $this->render('site/supporter', ['s' => $s, 'entries' => Supporters::entries((int) $s['id'])], [
            'title' => $s['name'] . ' — Sostenitori — ' . Settings::get('site_name'),
            'description' => excerpt((string) $s['description']) ?: $s['name'] . ' sostiene ' . Settings::get('site_name') . '.',
            'canonical' => $url, 'image' => $s['logo_path'] ? '/media/' . $s['logo_path'] : null,
            'breadcrumbs' => [['Home', '/'], ['Sostenitori', '/sostenitori/'], [$s['name'], $url]],
        ]);
    }

    /** /category/{slug}/ e /tag/{slug}/ di WordPress → archivio (modulo homesections) o 301 all'archivio del tipo. */
    public function category(string $slug, string $taxonomy = 'category'): Response
    {
        $map = ['blog' => '/blog/', 'portfolio' => '/portfolio/', 'progetti' => '/progetti/'];
        if ($taxonomy === 'category' && isset($map[$slug])) {
            return Response::redirect($map[$slug], 301);
        }
        $term = module('homesections') ? DB::one('SELECT id, slug, name FROM gf_terms WHERE taxonomy = ? AND slug = ?', [$taxonomy, $slug]) : null;
        if (!$term) {
            return $this->notFound();
        }
        $ids = $taxonomy === 'category' ? \GF\Modules\Categories::withChildren((int) $term['id']) : [(int) $term['id']];
        $total = HomeSections::categoryCount($ids);
        $current = max(1, (int) ($_GET['pagina'] ?? 1));
        $url = '/' . ($taxonomy === 'tag' ? 'tag' : 'category') . '/' . $term['slug'] . '/';
        return $this->render('site/archive', [
            'page' => ['title' => $term['name']], 'd' => [], 'type' => 'post',
            'entries' => HomeSections::categoryEntries($ids, self::PER_PAGE, ($current - 1) * self::PER_PAGE),
            'pagination' => ['current' => $current, 'pages' => (int) ceil($total / self::PER_PAGE), 'base' => $url],
        ], [
            'title' => $term['name'] . ' — ' . Settings::get('site_name'), 'description' => 'Articoli ' . ($taxonomy === 'tag' ? 'con il tag ' : 'nella categoria ') . $term['name'] . '.',
            'canonical' => $url . ($current > 1 ? '?pagina=' . $current : ''), 'noindex' => $total === 0,
            'breadcrumbs' => [['Home', '/'], [$term['name'], $url]],
        ]);
    }

    /** Pagina di una serie (episodi) o di un artista (brani). */
    public function audioTerm(string $tax, string $slug): Response
    {
        $term = Audio::bySlug($tax, $slug);
        if (!$term) {
            return $this->notFound();
        }
        $t = Audio::TAX[$tax];
        $url = '/' . $t['base'] . '/' . $term['slug'] . '/';
        $entries = Audio::entries((int) $term['id']);
        $parent = $tax === 'series' ? ['Podcast', '/podcast/'] : ['Artisti', '/artisti/'];
        return $this->render('site/audio-term', ['term' => $term, 'tax' => $tax, 't' => $t, 'entries' => $entries, 'tracks' => Audio::tracks($entries)], [
            'title' => $term['name'] . ' — ' . Settings::get('site_name'),
            'description' => excerpt((string) $term['description']) ?: $t['label'] . ': ' . $term['name'],
            'canonical' => $url, 'type' => $tax === 'artist' ? 'profile' : 'website',
            'image' => $term['cover_path'] ? '/media/' . $term['cover_path'] : null,
            'jsonld' => [['@context' => 'https://schema.org', '@type' => $tax === 'series' ? 'PodcastSeries' : 'MusicGroup', 'name' => $term['name'], 'url' => url($url)]],
            'breadcrumbs' => [['Home', '/'], $parent, [$term['name'], $url]],
        ]);
    }

    public function artists(): Response
    {
        return $this->render('site/artists', ['artists' => Audio::all('artist')], [
            'title' => 'Artisti — ' . Settings::get('site_name'), 'description' => 'Gli artisti del catalogo di ' . Settings::get('site_name') . '.',
            'canonical' => '/artisti/', 'breadcrumbs' => [['Home', '/'], ['Artisti', '/artisti/']],
        ]);
    }

    /** Ricerca nel catalogo (titoli, riassunti, serie, artisti). Con la query la pagina non entra nella cache. */
    public function search(): Response
    {
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if ($q !== '' && !(new RateLimiter(60, 60))->hit('search|' . client_ip())) {
            return new Response('Troppe ricerche, riprova tra un minuto.', 429, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => '60']);
        }
        $r = Audio::search($q);
        return $this->render('site/search', ['q' => $q, 'results' => $r['entries'], 'terms' => $r['terms'], 'tracks' => Audio::tracks($r['entries'])], [
            'title' => ($q !== '' ? 'Risultati per «' . $q . '»' : 'Cerca') . ' — ' . Settings::get('site_name'),
            'description' => 'Cerca nel catalogo di ' . Settings::get('site_name') . '.',
            'canonical' => '/cerca/', 'noindex' => $q !== '',
            'breadcrumbs' => [['Home', '/'], ['Cerca', '/cerca/']],
        ], 200, $q === '');
    }

    public function notFound(): Response
    {
        return $this->render('site/error', ['code' => 404, 'title' => 'Pagina non trovata', 'text' => 'La pagina che cerchi non esiste o è stata spostata.'], ['title' => 'Pagina non trovata', 'noindex' => true], 404, false);
    }

    public function gone(): Response
    {
        return $this->render('site/error', ['code' => 410, 'title' => 'Contenuto rimosso', 'text' => 'Questo contenuto è stato rimosso definitivamente.'], ['title' => 'Contenuto rimosso', 'noindex' => true], 410, false);
    }
}
