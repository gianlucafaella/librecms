<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Response;
use GF\Repositories\Content;
use GF\Repositories\Settings;

final class SeoController
{
    public function sitemap(array $p = []): Response
    {
        [$pages, $entries] = Content::sitemap();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($pages as $pg) {
            $loc = $pg['slug'] === 'home' ? '/' : '/' . $pg['slug'] . '/';
            $xml .= '<url><loc>' . e(url($loc)) . '</loc><lastmod>' . date('Y-m-d', strtotime($pg['updated_at'])) . "</lastmod></url>\n";
        }
        foreach ($entries as $en) {
            $xml .= '<url><loc>' . e(url(Content::entryUrl($en))) . '</loc><lastmod>' . date('Y-m-d', strtotime($en['updated_at'])) . "</lastmod></url>\n";
        }
        if (module('shop')) {
            $xml .= '<url><loc>' . e(url('/negozio/')) . "</loc></url>\n";
            foreach (\GF\Core\Database::all('SELECT slug FROM gf_product_categories ORDER BY id') as $c) {
                $xml .= '<url><loc>' . e(url('/negozio/categoria/' . $c['slug'] . '/')) . "</loc></url>\n";
            }
            foreach (\GF\Core\Database::all("SELECT slug, updated_at FROM gf_products WHERE status = 'published' ORDER BY id") as $p) {
                $xml .= '<url><loc>' . e(url('/prodotto/' . $p['slug'] . '/')) . '</loc><lastmod>' . date('Y-m-d', strtotime($p['updated_at'])) . "</lastmod></url>\n";
            }
        }
        return Response::text($xml . '</urlset>', 'application/xml');
    }

    public function robots(array $p = []): Response
    {
        $txt = "User-agent: *\nDisallow: /admin/\nDisallow: /install/\nDisallow: /api/\n\n"
            // Riserva TDM (art. 4 Dir. UE 2019/790): blocco dei crawler noti per l'addestramento IA.
            . "User-agent: GPTBot\nUser-agent: ClaudeBot\nUser-agent: anthropic-ai\nUser-agent: Google-Extended\nUser-agent: CCBot\nUser-agent: PerplexityBot\nUser-agent: Bytespider\nUser-agent: Applebot-Extended\nUser-agent: meta-externalagent\nDisallow: /\n\n"
            . 'Sitemap: ' . url('/sitemap.xml') . "\n";
        return Response::text($txt);
    }

    public function feed(array $p = []): Response
    {
        $name = Settings::get('site_name');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<rss version=\"2.0\" xmlns:atom=\"http://www.w3.org/2005/Atom\"><channel>"
            . '<title>' . e($name . ' — Blog') . '</title><link>' . e(url('/blog/')) . '</link>'
            . '<atom:link href="' . e(url('/feed/')) . '" rel="self" type="application/rss+xml"/>'
            . '<description>' . e(Settings::get('default_description')) . '</description><language>it-IT</language>';
        foreach (Content::entries('post', 20) as $en) {
            $link = url(Content::entryUrl($en));
            $xml .= '<item><title>' . e($en['title']) . '</title><link>' . e($link) . '</link><guid>' . e($link) . '</guid>'
                . '<pubDate>' . date(DATE_RSS, strtotime($en['published_at'])) . '</pubDate>'
                . '<description>' . e($en['excerpt'] ?: excerpt((string) $en['body'], 300)) . '</description></item>';
        }
        return Response::text($xml . '</channel></rss>', 'application/rss+xml');
    }
}
