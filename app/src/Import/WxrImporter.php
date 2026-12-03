<?php
declare(strict_types=1);

namespace GF\Import;

use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;
use GF\Modules\Footnotes;

/**
 * Importa un export WordPress (WXR 1.2): articoli, pagine semplici o Elementor, categorie, tag, allegati, menu.
 * Mantiene slug e date originali. Idempotente (aggiorna per tipo+slug). Non tocca il sito WordPress online.
 * Gli allegati vengono copiati da una copia locale di wp-content/uploads, se fornita.
 * Comportamento per sito da SITE['import'] (senza: comportamento originale di gianlucafaella):
 *  - posts: tipo per tutti gli articoli (altrimenti per categoria, CATEGORY_TYPE)
 *  - structured: pagine ricostruite dal CMS e non importate; skip: pagine da non importare
 *  - redirects: [vecchio => nuovo] 301 aggiuntivi; placeholders: sottostringhe di embed segnaposto da scartare
 */
final class WxrImporter
{
    private const NS = ['wp' => 'http://wordpress.org/export/1.2/', 'content' => 'http://purl.org/rss/1.0/modules/content/',
        'excerpt' => 'http://wordpress.org/export/1.2/excerpt/', 'dc' => 'http://purl.org/dc/elements/1.1/'];
    private const CATEGORY_TYPE = ['blog' => 'post', 'portfolio' => 'portfolio', 'progetti' => 'project'];
    /** Pagine WordPress ricostruite come pagine strutturate (seed), quindi non importate come HTML. */
    private const STRUCTURED = ['homepage', 'profilo', 'cv', 'portfolio', 'progetti', 'blog', 'download', 'contatti', 'cookie-policy-ue'];

    private array $report = ['imported' => [], 'skipped' => [], 'preserved' => [], 'redirects' => [], 'missing_files' => [], 'links_to_fix' => []];
    private array $attachments = [];
    private array $authors = [];
    private array $menu = [];
    private array $imported = ['gf_pages' => [], 'gf_entries' => []];
    private array $redirectMap = [];
    private string $siteHost = '';
    private array $opt;
    private bool $profiled;

    public function __construct(private string $mediaDir, private ?string $uploadsDir = null, private bool $dryRun = false)
    {
        $this->profiled = defined('SITE') && isset(SITE['import']);
        $this->opt = ($this->profiled ? SITE['import'] : []) + ['posts' => null, 'structured' => self::STRUCTURED, 'skip' => [], 'redirects' => [], 'placeholders' => [], 'content' => []];
    }

    public function import(string $file): array
    {
        $xml = @simplexml_load_file($file, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA | LIBXML_PARSEHUGE);
        if ($xml === false) {
            throw new \RuntimeException('File WXR non leggibile');
        }
        $channel = $xml->channel;
        $this->siteHost = preg_replace('/^www\./', '', (string) parse_url((string) $channel->link, PHP_URL_HOST));
        foreach ($channel->children(self::NS['wp'])->author as $a) {
            $this->authors[(string) $a->author_login] = trim((string) $a->author_display_name) ?: (string) $a->author_login;
        }

        foreach ($channel->item as $item) {
            $wp = $item->children(self::NS['wp']);
            if ((string) $wp->post_type === 'attachment') {
                $this->attachments[(int) $wp->post_id] = ['url' => (string) $wp->attachment_url, 'title' => (string) $item->title];
            } elseif ((string) $wp->post_type === 'nav_menu_item') {
                $meta = $this->meta($wp);
                if (($meta['_menu_item_object'] ?? '') === 'page' && ($meta['_menu_item_menu_item_parent'] ?? '0') === '0') {
                    $this->menu[(int) $meta['_menu_item_object_id']] = (int) $wp->menu_order;
                }
            }
        }

        DB::pdo()->beginTransaction();
        try {
            foreach ($channel->item as $item) {
                $wp = $item->children(self::NS['wp']);
                $type = (string) $wp->post_type;
                $status = (string) $wp->status;
                $slug = (string) $wp->post_name;
                if ($type === 'post') {
                    $this->importPost($item, $wp, $status);
                } elseif ($type === 'page') {
                    $this->importPage($item, $wp, $slug, $status);
                } elseif (!in_array($type, ['attachment', 'nav_menu_item'], true)) {
                    $this->report['skipped'][] = "$type: " . ((string) $item->title ?: $slug) . ' (elemento tecnico di WordPress/Elementor/GiveWP)';
                }
            }
            $this->addRedirect('/homepage/', '/');
            foreach ($this->opt['redirects'] as $from => $to) {
                $this->addRedirect($from, $to);
            }
            if ($this->profiled) {
                $this->relink();
            }
            $this->dryRun ? DB::pdo()->rollBack() : DB::pdo()->commit();
        } catch (\Throwable $e) {
            DB::pdo()->rollBack();
            throw $e;
        }
        if (!$this->dryRun) {
            Cache::flush();
        }
        return $this->report;
    }

    private function importPost(\SimpleXMLElement $item, \SimpleXMLElement $wp, string $status): void
    {
        $slug = (string) $wp->post_name;
        $cats = [];
        $tags = [];
        foreach ($item->category as $c) {
            $domain = (string) $c['domain'];
            $nice = (string) $c['nicename'];
            if ($domain === 'category') {
                $cats[$nice] = (string) $c;
            } elseif ($domain === 'post_tag') {
                $tags[$nice] = (string) $c;
            }
        }
        $type = $this->opt['posts'];
        foreach (array_keys($cats) as $nice) {
            $type ??= self::CATEGORY_TYPE[$nice] ?? null;
        }
        if ($type === null) {
            $this->report['skipped'][] = "post: $slug (categoria non mappata: " . implode(', ', array_keys($cats)) . ')';
            return;
        }

        $meta = $this->meta($wp);
        $coverId = isset($meta['_thumbnail_id']) ? $this->media((int) $meta['_thumbnail_id']) : null;
        $raw = (string) $item->children(self::NS['content'])->encoded;
        $data = [];
        if (module('footnotes') && !empty($meta['footnotes'])) {
            [$raw, $data] = $this->footnotes($raw, (string) $meta['footnotes'], "$type/$slug");
        }
        $body = HtmlCleaner::clean($this->prepare($raw, "$type/$slug"), fn ($u) => $this->rewriteUrl($u, "$type/$slug"));
        $excerpt = trim(strip_tags((string) $item->children(self::NS['excerpt'])->encoded));
        $date = (string) $wp->post_date;
        $now = date('Y-m-d H:i:s');
        $row = [
            'title' => html_entity_decode((string) $item->title, ENT_QUOTES, 'UTF-8'),
            'excerpt' => $excerpt !== '' ? $excerpt : null,
            'body' => $body,
            'cover_media_id' => $coverId,
            'status' => $status === 'publish' ? 'published' : 'draft',
            'wp_id' => (int) $wp->post_id,
            'published_at' => $date,
            'updated_at' => $now,
        ] + $this->seo($meta);
        if ($data) {
            $row['data'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $id = DB::value('SELECT id FROM gf_entries WHERE type = ? AND slug = ?', [$type, $slug]);
        if ($id) {
            $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($row)));
            DB::run("UPDATE gf_entries SET $sets WHERE id = ?", [...array_values($row), $id]);
        } else {
            $id = DB::insert('gf_entries', $row + ['type' => $type, 'slug' => $slug, 'created_at' => $date]);
        }
        foreach (['category' => $cats, 'tag' => $tags] as $tax => $terms) {
            foreach ($terms as $nice => $name) {
                DB::run('INSERT IGNORE INTO gf_terms (taxonomy, slug, name) VALUES (?, ?, ?)', [$tax, $nice, $name]);
                $tid = DB::value('SELECT id FROM gf_terms WHERE taxonomy = ? AND slug = ?', [$tax, $nice]);
                DB::run('INSERT IGNORE INTO gf_entry_terms (entry_id, term_id) VALUES (?, ?)', [$id, $tid]);
                if ($this->profiled) {
                    $this->addRedirect('/' . ($tax === 'tag' ? 'tag' : 'category') . "/$nice/feed/", '/feed/');
                }
            }
        }
        if (module('authors') && ($login = (string) $item->children(self::NS['dc'])->creator) !== '') {
            $this->linkAuthor((int) $id, $login);
        }
        $url = \GF\Repositories\Content::entryUrl(['type' => $type, 'slug' => $slug]);
        $old = (string) parse_url((string) $item->link, PHP_URL_PATH);
        $this->imported['gf_entries'][] = (int) $id;
        $this->report['imported'][] = "$type: $slug";
        if ($old !== '' && $old !== $url && $this->profiled) {
            $this->addRedirect($old, $url);
        } else {
            $this->report['preserved'][] = $url;
        }
    }

    private function importPage(\SimpleXMLElement $item, \SimpleXMLElement $wp, string $slug, string $status): void
    {
        $meta = $this->meta($wp);
        if ($slug === '' || in_array($slug, $this->opt['skip'], true)) {
            $this->report['skipped'][] = 'page: ' . ($slug ?: (string) $item->title) . ($status === 'publish' ? ' (non importata: vedi i redirect)' : " ($status, non importata)");
            return;
        }
        if (in_array($slug, $this->opt['structured'], true)) {
            $this->report['skipped'][] = "page: $slug (ricostruita come pagina strutturata modificabile dal CMS)";
            $this->report['preserved'][] = $slug === 'homepage' ? '/' : "/$slug/";
            if ($slug === 'homepage' && module('homesections')) {
                $this->homeTexts((string) $item->children(self::NS['content'])->encoded);
            }
            return;
        }
        $title = html_entity_decode((string) $item->title, ENT_QUOTES, 'UTF-8');
        $raw = (string) $item->children(self::NS['content'])->encoded;
        if (isset($this->opt['content'][$slug])) {
            // Testo fornito dal profilo del sito al posto di quello generato da un plugin (es. cookie policy di Complianz).
            $raw = (string) file_get_contents($this->opt['content'][$slug]);
        }
        if ($this->profiled && isset($meta['_elementor_data'])) {
            // Il titolo è già l'h1 della pagina: tolto dal corpo; il punto finale stilistico lo aggiunge il tema.
            $raw = preg_replace('#<h1[^>]*>\s*' . preg_quote(htmlspecialchars($title, ENT_NOQUOTES), '#') . '\s*</h1>#iu', '', $raw, 1) ?? $raw;
            $title = rtrim($title, '.') ?: $title;
        }
        if ($this->profiled) {
            // Moduli e form di GiveWP: sostituiti dal modulo stripe (form di donazione e pagine di esito).
            $raw = preg_replace('/\[give_[a-z_]+[^\]]*\]/', '', $raw) ?? $raw;
        }
        $body = HtmlCleaner::clean($this->prepare($raw, "page/$slug"), fn ($u) => $this->rewriteUrl($u, "page/$slug"));
        if ($this->profiled) {
            $body = $this->tidy($body);
            if (isset($meta['_elementor_data'])) {
                $body = $this->quotes($body, (string) $meta['_elementor_data']);
            }
            if (trim(strip_tags($body, '<img><figure>')) === '') {
                $this->report['skipped'][] = "page: $slug (solo moduli GiveWP: la pagina è generata dal CMS)";
                return;
            }
        }
        $exists = DB::one('SELECT id, body FROM gf_pages WHERE slug = ?', [$slug]);
        $now = date('Y-m-d H:i:s');
        $menu = $this->profiled && isset($this->menu[(int) $wp->post_id]) ? ['in_menu' => 1, 'sort' => $this->menu[(int) $wp->post_id]] : [];
        if ($exists) {
            $row = ['body' => $body, 'updated_at' => $now] + $menu + ($this->profiled ? $this->seo($meta) : []);
            $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($row)));
            DB::run("UPDATE gf_pages SET $sets WHERE id = ?", [...array_values($row), $exists['id']]);
        } else {
            DB::insert('gf_pages', ['slug' => $slug, 'title' => $title, 'template' => 'page', 'body' => $body,
                'status' => $status === 'publish' ? 'published' : 'draft', 'published_at' => (string) $wp->post_date, 'created_at' => $now, 'updated_at' => $now]
                + $menu + ($this->profiled ? $this->seo($meta) : []));
        }
        $this->imported['gf_pages'][] = (int) DB::value('SELECT id FROM gf_pages WHERE slug = ?', [$slug]);
        $this->report['imported'][] = "page: $slug";
        $this->report['preserved'][] = "/$slug/";
        if (str_contains($body, '[') && preg_match('/\[[a-z_-]+[^\]]*\]/', $body)) {
            $this->report['links_to_fix'][] = "page/$slug: contiene shortcode WordPress da sostituire";
        }
    }

    /**
     * Prima della sanificazione: video/audio scritti come URL nudo (Elementor, oEmbed) → segnaposto del modulo embeds;
     * segnaposto predefiniti di Elementor (opt placeholders) scartati.
     */
    private function prepare(string $html, string $context): string
    {
        if (!module('embeds')) {
            return $html;
        }
        return preg_replace_callback('#(^|>)\s*(https?://[^\s<>"]+)\s*(?=<|$)#m', function ($m) use ($context) {
            $url = html_entity_decode($m[2], ENT_QUOTES);
            foreach ($this->opt['placeholders'] as $p) {
                if (str_contains($url, $p)) {
                    $this->report['skipped'][] = "$context: embed segnaposto di Elementor $url";
                    return $m[1];
                }
            }
            $local = $this->rewriteUrl($url, $context);
            $value = \GF\Modules\Embeds::normalize(str_starts_with($local, '/media/') ? $local : $url);
            if ($value === null) {
                return $m[0];
            }
            return $m[1] . '<figure data-embed="' . htmlspecialchars($value, ENT_QUOTES) . '"></figure>';
        }, $html) ?? $html;
    }

    /**
     * Dopo la sanificazione (pagine Elementor): testo e link rimasti fuori dai blocchi → paragrafi; più link di fila → elenco;
     * bibliografie scritte a mano («¹Autore… ²Autore…») → un paragrafo per voce; liste di pulsanti senza link (condivisione) eliminate.
     */
    private function tidy(string $html): string
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="r">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        $root = $doc->getElementById('r');
        $inline = ['a', 'strong', 'b', 'em', 'i', 'u', 'code', 'sup', 'sub', 'br', '#text'];
        $out = [];
        $run = [];
        $flush = function () use (&$run, &$out, $doc) {
            if (trim(implode('', array_map(fn ($n) => $n->textContent, $run))) === '') {
                $run = [];
                return;
            }
            $links = array_values(array_filter($run, fn ($n) => $n->nodeName === 'a'));
            if (count($links) >= 2 && trim(implode('', array_map(fn ($n) => $n->nodeName === 'a' ? '' : $n->textContent, $run))) === ''
                && !array_filter($links, fn ($a) => trim($a->textContent) === '' || $a->getElementsByTagName('img')->length)) {
                $ul = $doc->createElement('ul');
                foreach ($links as $a) {
                    $label = trim(preg_replace('/\s+/u', ' ', $a->textContent));
                    while ($a->firstChild) {
                        $a->removeChild($a->firstChild);
                    }
                    $a->appendChild($doc->createTextNode($label));
                    $ul->appendChild($doc->createElement('li'))->appendChild($a);
                }
                $out[] = $ul;
                $run = [];
                return;
            }
            $p = $doc->createElement('p');
            foreach ($run as $n) {
                if ($n instanceof \DOMText) {
                    // Bibliografia scritta a mano: nuova voce a ogni numero in apice seguito da maiuscola.
                    while (preg_match('/(?<=\S)\s*([¹²³⁴⁵⁶⁷⁸⁹]+\s?[A-ZÀ-Ý])/u', $n->data, $m, PREG_OFFSET_CAPTURE)) {
                        $rest = $n->splitText(mb_strlen(substr($n->data, 0, $m[1][1]), 'UTF-8'));
                        $n->data = preg_replace('/\s+/u', ' ', $n->data);
                        $p->appendChild($n);
                        $out[] = $p;
                        $p = $doc->createElement('p');
                        $n = $rest;
                    }
                    $n->data = preg_replace('/\s+/u', ' ', $n->data);
                }
                $p->appendChild($n);
            }
            $out[] = $p;
            foreach ($out as $block) {
                if ($block->nodeName === 'p') {
                    foreach ((new \DOMXPath($doc))->query('.//text()', $block) as $t) {
                        $t->data = preg_replace('/\s+/u', ' ', $t->data);
                    }
                }
            }
            $run = [];
        };
        foreach (iterator_to_array($root->childNodes) as $n) {
            if (in_array($n->nodeName, $inline, true)) {
                $run[] = $n;
                continue;
            }
            $flush();
            if ($n->nodeName === 'ul' && !(new \DOMXPath($doc))->query('.//a[@href]', $n)->length && (new \DOMXPath($doc))->query('.//a', $n)->length) {
                continue; // pulsanti di condivisione di Elementor (senza href dopo la pulizia)
            }
            $out[] = $n;
        }
        $flush();
        $html = '';
        foreach ($out as $n) {
            $html .= trim($doc->saveHTML($n)) . "\n";
        }
        return trim(preg_replace(['#<p>\s+#', '#\s+</p>#', '#(</(?:p|h[2-4]|ul|ol|figure|pre|table|blockquote)>)\s+<#', '/[ \t]{2,}/'], ['<p>', '</p>', "$1\n<", ' '], $html));
    }

    /**
     * Citazioni di Elementor (widget xpro-block-quote): nel post_content restano due paragrafi qualsiasi (testo, poi autore e fonte).
     * Con i dati del widget si ricostruisce <blockquote><p>testo</p><p>autore fonte</p></blockquote>.
     */
    private function quotes(string $html, string $elementor): string
    {
        $found = [];
        $walk = function ($node) use (&$walk, &$found) {
            if (!is_array($node)) {
                return;
            }
            if (($node['widgetType'] ?? '') === 'xpro-block-quote' && !empty($node['settings']['quote_description'])) {
                $found[] = $node['settings'];
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk(json_decode($elementor, true));
        if (!$found) {
            return $html;
        }
        $norm = fn (string $t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="r">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        $root = $doc->getElementById('r');
        foreach ($found as $q) {
            $text = $norm((string) $q['quote_description']);
            $who = $norm((string) ($q['quote_title'] ?? ''));
            foreach (iterator_to_array($root->childNodes) as $p) {
                if ($p->nodeName !== 'p' || $norm($p->textContent) !== $text) {
                    continue;
                }
                $bq = $doc->createElement('blockquote');
                $root->replaceChild($bq, $p);
                $bq->appendChild($p);
                $next = $bq->nextSibling;
                while ($next instanceof \DOMText && trim($next->data) === '') {
                    $next = $next->nextSibling;
                }
                if ($who !== '' && $next && $next->nodeName === 'p' && str_starts_with($norm($next->textContent), $who)) {
                    $bq->appendChild($next);
                }
                break;
            }
        }
        $out = '';
        foreach ($root->childNodes as $n) {
            $out .= $doc->saveHTML($n);
        }
        return $out;
    }

    /** Link interni del contenuto importato che puntano a URL reindirizzati → direttamente al nuovo indirizzo. */
    private function relink(): void
    {
        $map = array_filter($this->redirectMap, fn ($k) => str_starts_with($k, '/') && !str_starts_with($k, '/wp-content/'), ARRAY_FILTER_USE_KEY);
        foreach ($this->imported as $table => $ids) {
            foreach (array_unique($ids) as $id) {
                $body = (string) DB::value("SELECT body FROM $table WHERE id = ?", [$id]);
                $new = strtr($body, array_combine(array_map(fn ($k) => 'href="' . $k . '"', array_keys($map)), array_map(fn ($v) => 'href="' . $v . '"', $map)));
                if ($new !== $body) {
                    DB::run("UPDATE $table SET body = ? WHERE id = ?", [$new, $id]);
                }
            }
        }
    }

    /** Note di Gutenberg (meta footnotes + <sup data-fn>) → note del modulo footnotes. */
    private function footnotes(string $html, string $json, string $context): array
    {
        $notes = [];
        foreach (json_decode($json, true) ?: [] as $n) {
            if (is_array($n) && isset($n['id'], $n['content'])) {
                $notes[] = ['id' => (string) $n['id'], 'text' => preg_replace_callback('#href="([^"]+)"#', fn ($m) => 'href="' . htmlspecialchars($this->rewriteUrl(html_entity_decode($m[1]), $context), ENT_QUOTES) . '"', (string) $n['content'])];
            }
        }
        $html = preg_replace('#<sup[^>]*\bdata-fn="([A-Za-z0-9-]+)"[^>]*>.*?</sup>#s', '<sup data-note="$1"></sup>', $html) ?? $html;
        // Il blocco note di WordPress e il titolo che lo precede: il tema genera la sezione note.
        $html = preg_replace('#(<!-- wp:paragraph[^>]*-->\s*<p[^>]*>\s*(Bibliografia|Note)\s*</p>\s*<!-- /wp:paragraph -->\s*)?<!-- wp:footnotes /-->#i', '', $html) ?? $html;
        return [$html, Footnotes::fromInput(['notes' => $notes])];
    }

    /** Homepage Elementor → testi delle sezioni (solo campi ancora vuoti): primo blocco = presentazione, secondo = missione. */
    private function homeTexts(string $html): void
    {
        $home = DB::one("SELECT id, data FROM gf_pages WHERE slug = 'home'");
        if (!$home) {
            return;
        }
        preg_match_all('#<h1[^>]*>(.*?)</h1>(.*?)(?=<h1|$)#s', $html, $blocks, PREG_SET_ORDER);
        $text = fn (string $part) => trim(strip_tags(HtmlCleaner::clean($part), '<p><strong><em><b><i><a><br>'));
        $data = json_data($home['data']);
        $fill = [];
        if (isset($blocks[0]) && ($t = $text($blocks[0][2])) !== '') {
            $fill['about'] = $t;
        }
        if (isset($blocks[1]) && ($t = $text($blocks[1][2])) !== '') {
            $fill['mission_title'] = rtrim(trim(strip_tags($blocks[1][1])), '.');
            $fill['mission'] = $t;
        }
        $changed = false;
        foreach ($fill as $k => $v) {
            if (trim(strip_tags((string) ($data[$k] ?? ''))) === '' || ($k === 'mission_title' && empty($data['mission']))) {
                $data[$k] = $v;
                $changed = true;
            }
        }
        if ($changed) {
            DB::run('UPDATE gf_pages SET data = ? WHERE id = ?', [json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $home['id']]);
            $this->report['imported'][] = 'homepage: testi di presentazione e missione nelle sezioni della home';
        }
    }

    /** Autore WordPress → profilo autore (creato per nome se manca) collegato all'articolo; /author/<login>/ → 301. */
    private function linkAuthor(int $entryId, string $login): void
    {
        $name = $this->authors[$login] ?? $login;
        $aid = DB::value('SELECT id FROM gf_authors WHERE name = ?', [$name]);
        if (!$aid) {
            $now = date('Y-m-d H:i:s');
            $aid = DB::insert('gf_authors', ['slug' => \GF\Modules\Authors::uniqueSlug($name), 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::run('INSERT IGNORE INTO gf_entry_authors (entry_id, author_id, position) VALUES (?, ?, 0)', [$entryId, $aid]);
        $this->addRedirect('/author/' . rawurlencode($login) . '/', '/autori/' . DB::value('SELECT slug FROM gf_authors WHERE id = ?', [$aid]) . '/');
    }

    /** Titolo e descrizione SEO scritti a mano (AIOSEO o Rank Math); i modelli con variabili #… o %…% sono ignorati. */
    private function seo(array $meta): array
    {
        $pick = function (array $keys) use ($meta): ?string {
            foreach ($keys as $k) {
                $v = trim(html_entity_decode((string) ($meta[$k] ?? ''), ENT_QUOTES, 'UTF-8'));
                if ($v !== '' && !preg_match('/#[a-z_]+|%[a-z_]+%/i', $v)) {
                    return $v;
                }
            }
            return null;
        };
        return array_filter(['seo_title' => $pick(['_aioseo_title', 'rank_math_title']), 'seo_description' => $pick(['_aioseo_description', 'rank_math_description'])]);
    }

    private function meta(\SimpleXMLElement $wp): array
    {
        $out = [];
        foreach ($wp->postmeta as $m) {
            $out[(string) $m->meta_key] = (string) $m->meta_value;
        }
        return $out;
    }

    /** Crea/aggiorna il record media e copia il file dalla copia locale degli uploads, se presente. */
    private function media(int $attachmentId): ?int
    {
        $att = $this->attachments[$attachmentId] ?? null;
        if (!$att || !preg_match('#/wp-content/uploads/(.+)$#', $att['url'], $m)) {
            return null;
        }
        $this->copyUpload($m[1]);
        return $this->mediaRecord($m[1], $att['url'], $att['title']);
    }

    /** Record della libreria media per un file degli uploads (upsert per percorso). */
    private function mediaRecord(string $relative, string $url, string $title): int
    {
        $rel = 'uploads/' . $relative;
        $abs = $this->mediaDir . '/' . $rel;
        $info = is_file($abs) ? @getimagesize($abs) : false;
        $data = ['original_url' => $url, 'alt' => $title, 'title' => $title,
            'mime' => $info['mime'] ?? (is_file($abs) ? (string) mime_content_type($abs) : ''), 'size' => is_file($abs) ? filesize($abs) : 0, 'width' => $info[0] ?? null, 'height' => $info[1] ?? null];
        $id = DB::value('SELECT id FROM gf_media WHERE path = ?', [$rel]);
        if ($id) {
            $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($data)));
            DB::run("UPDATE gf_media SET $sets WHERE id = ?", [...array_values($data), $id]);
            return (int) $id;
        }
        return DB::insert('gf_media', $data + ['path' => $rel, 'created_at' => date('Y-m-d H:i:s')]);
    }

    private function copyUpload(string $relative): void
    {
        $relative = str_replace('\\', '/', $relative);
        if (str_contains($relative, '..')) {
            return;
        }
        if ($this->profiled) {
            $this->addRedirect('/wp-content/uploads/' . $relative, '/media/uploads/' . $relative);
        }
        $dest = $this->mediaDir . '/uploads/' . $relative;
        if (is_file($dest)) {
            return;
        }
        $src = $this->uploadsDir ? $this->uploadsDir . '/' . $relative : null;
        if ($src && is_file($src)) {
            if (!$this->dryRun) {
                @mkdir(dirname($dest), 0755, true);
                copy($src, $dest);
            }
            return;
        }
        $this->report['missing_files'][$relative] = 'uploads/' . $relative;
    }

    /** Riscrive gli URL del vecchio sito: uploads → /media/uploads, link interni → percorsi relativi. */
    private function rewriteUrl(string $url, string $context): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && $host !== $this->siteHost && $host !== 'www.' . $this->siteHost) {
            return $url;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('#^/wp-content/uploads/(.+)$#', $path, $m)) {
            $this->copyUpload($m[1]);
            if (!$this->dryRun && is_file($this->mediaDir . '/uploads/' . $m[1])) {
                // Anche i file usati nel testo (immagini, PDF, video) entrano nella libreria media, con il titolo dell'allegato WordPress.
                $base = preg_replace('/-\d+x\d+(?=\.\w+$)|-scaled(?=\.\w+$)/', '', $m[1]);
                $att = array_values(array_filter($this->attachments, fn ($a) => preg_replace('/-scaled(?=\.\w+$)/', '', (string) preg_replace('#^.*/wp-content/uploads/#', '', $a['url'])) === $base))[0] ?? null;
                $this->mediaRecord($m[1], $url, $att['title'] ?? pathinfo($m[1], PATHINFO_FILENAME));
            }
            return '/media/uploads/' . $m[1];
        }
        if (str_starts_with($path, '/wp-')) {
            $this->report['links_to_fix'][] = "$context: $url";
            return $url;
        }
        return $host ? ($path ?: '/') . (($q = parse_url($url, PHP_URL_QUERY)) ? '?' . $q : '') : $url;
    }

    private function addRedirect(string $from, string $to): void
    {
        DB::run('INSERT IGNORE INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW())', [$from, $to]);
        $this->redirectMap[$from] = $to;
        $this->report['redirects'][] = "$from → $to (301)";
    }

    public static function formatReport(array $r): string
    {
        $out = "# Report importazione WordPress\n\nData: " . date('Y-m-d H:i') . "\n";
        $sections = ['imported' => 'Elementi importati', 'skipped' => 'Elementi non importati', 'preserved' => 'URL preservati',
            'redirects' => 'URL reindirizzati', 'missing_files' => 'File mancanti (copiare in public/media/)', 'links_to_fix' => 'Collegamenti da correggere'];
        foreach ($sections as $k => $title) {
            $items = array_values(array_unique($r[$k]));
            $out .= "\n## $title (" . count($items) . ")\n\n" . ($items ? '- ' . implode("\n- ", $items) : '_Nessuno_') . "\n";
        }
        return $out;
    }
}
