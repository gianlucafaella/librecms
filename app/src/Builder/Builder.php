<?php
declare(strict_types=1);

namespace GF\Builder;

use GF\Core\HtmlCleaner;
use GF\Repositories\Content;

/**
 * Builder visuale delle pagine (LibreCMS): sezioni → colonne → widget, salvati in gf_pages.data
 * come `mode: "builder"` e `builder: [...]`. Tutto passa da sanitize() al salvataggio e il render
 * usa solo classi CSS (la CSP vieta gli stili inline): niente HTML o stili liberi.
 */
final class Builder
{
    public const LAYOUTS = ['1' => [1], '1-1' => [1, 1], '2-1' => [2, 1], '1-2' => [1, 2], '1-1-1' => [1, 1, 1], '1-1-1-1' => [1, 1, 1, 1]];

    /** Impostazioni di sezione: opzioni ammesse (la prima è il valore predefinito). */
    public const SECTION = [
        'width' => ['wide' => 'Larga', 'narrow' => 'Stretta', 'full' => 'Tutta la pagina'],
        'bg' => ['none' => 'Nessuno', 'soft' => 'Tenue', 'brand' => 'Colore del marchio', 'dark' => 'Scuro', 'image' => 'Immagine'],
        'pad' => ['m' => 'Media', 's' => 'Piccola', 'l' => 'Grande'],
        'align' => ['left' => 'A sinistra', 'center' => 'Centrato'],
        'valign' => ['top' => 'In alto', 'center' => 'Al centro'],
    ];

    private const ALIGN = ['left' => 'Sinistra', 'center' => 'Centro', 'right' => 'Destra'];
    private const COLS = ['3' => '3', '2' => '2', '4' => '4'];

    /**
     * Widget: etichetta e campi. Tipi di campo: text, textarea, html (editor visuale), url, image (/media/…),
     * select (opzioni, la prima predefinita), number [min, max], list (sottocampi ripetibili).
     */
    public const WIDGETS = [
        'heading' => ['Titolo', ['text' => ['text', 'Testo'], 'level' => ['select', 'Livello', ['h2' => 'Titolo (H2)', 'h3' => 'Sottotitolo (H3)', 'h4' => 'Piccolo (H4)']], 'align' => ['select', 'Allineamento', self::ALIGN]]],
        'text' => ['Testo', ['html' => ['html', 'Testo']]],
        'image' => ['Immagine', ['src' => ['image', 'Immagine'], 'alt' => ['text', 'Testo alternativo'], 'caption' => ['text', 'Didascalia'], 'url' => ['url', 'Collegamento (facoltativo)']]],
        'button' => ['Pulsante', ['label' => ['text', 'Etichetta'], 'url' => ['url', 'Indirizzo'], 'style' => ['select', 'Stile', ['primary' => 'Principale', 'ghost' => 'Secondario', 'link' => 'Link']], 'align' => ['select', 'Allineamento', self::ALIGN]]],
        'hero' => ['Copertina (hero)', ['title' => ['text', 'Titolo'], 'text' => ['textarea', 'Testo'], 'label' => ['text', 'Pulsante'], 'url' => ['url', 'Indirizzo del pulsante'], 'image' => ['image', 'Immagine di sfondo'], 'height' => ['select', 'Altezza', ['m' => 'Media', 'l' => 'Grande', 's' => 'Bassa']]]],
        'slider' => ['Slider', ['slides' => ['list', 'Slide', ['image' => ['image', 'Immagine'], 'title' => ['text', 'Titolo'], 'text' => ['textarea', 'Testo'], 'label' => ['text', 'Pulsante'], 'url' => ['url', 'Indirizzo']]], 'autoplay' => ['select', 'Scorrimento automatico', ['yes' => 'Sì (6 secondi)', 'no' => 'No']]]],
        'gallery' => ['Galleria', ['images' => ['list', 'Immagini', ['src' => ['image', 'Immagine'], 'alt' => ['text', 'Testo alternativo']]], 'cols' => ['select', 'Colonne', self::COLS]]],
        'cards' => ['Schede', ['items' => ['list', 'Schede', ['image' => ['image', 'Immagine'], 'title' => ['text', 'Titolo'], 'text' => ['textarea', 'Testo'], 'url' => ['url', 'Indirizzo']]], 'cols' => ['select', 'Colonne', self::COLS]]],
        'video' => ['Video o audio', ['url' => ['url', 'Indirizzo (YouTube, Vimeo, Spotify, SoundCloud o /media/…)'], 'caption' => ['text', 'Didascalia']]],
        'accordion' => ['Fisarmonica (FAQ)', ['items' => ['list', 'Voci', ['title' => ['text', 'Domanda o titolo'], 'html' => ['html', 'Risposta']]]]],
        'tabs' => ['Schede a linguette', ['items' => ['list', 'Linguette', ['title' => ['text', 'Titolo'], 'html' => ['html', 'Contenuto']]]]],
        'quote' => ['Citazione', ['text' => ['textarea', 'Citazione'], 'author' => ['text', 'Autore']]],
        'posts' => ['Ultimi contenuti', ['type' => ['select', 'Tipo', []], 'count' => ['number', 'Quanti', [1, 12]], 'layout' => ['select', 'Vista', ['grid' => 'Griglia', 'list' => 'Elenco']]]],
        'spacer' => ['Spazio', ['size' => ['select', 'Altezza', ['m' => 'Media', 's' => 'Piccola', 'l' => 'Grande']]]],
        'divider' => ['Separatore', []],
    ];

    /** @var array<string, array> widget aggiunti da altri moduli (es. negozio): [etichetta, campi] */
    private static array $extra = [];
    /** @var array<string, callable> render dei widget aggiunti */
    private static array $renderers = [];

    public static function register(string $type, array $def, callable $render): void
    {
        self::$extra[$type] = $def;
        self::$renderers[$type] = $render;
    }

    /** Widget disponibili; «posts» elenca i tipi di contenuto attivi. */
    public static function widgets(): array
    {
        if (module('shop') && !isset(self::$extra['products'])) {
            \GF\Modules\Shop::registerBuilder();
        }
        $w = self::WIDGETS;
        $w['posts'][1]['type'][2] = array_map(fn ($t) => $t['plural'], Content::types()) ?: ['post' => 'Articoli'];
        return $w + self::$extra;
    }

    /** Schema per l'editor del pannello. */
    public static function schema(): array
    {
        return [
            'layouts' => array_map('strval', array_keys(self::LAYOUTS)), // PHP rende intera la chiave '1'
            'section' => self::SECTION,
            'widgets' => array_map(fn ($d) => ['label' => $d[0], 'fields' => $d[1]], self::widgets()),
            'templates' => Templates::all(),
        ];
    }

    // --- Sanificazione --------------------------------------------------------------------------

    /** Struttura valida e pulita (al massimo 60 sezioni, 40 widget per colonna, 50 voci per elenco). */
    public static function sanitize(mixed $sections): array
    {
        $out = [];
        foreach (array_slice(is_array($sections) ? array_values($sections) : [], 0, 60) as $s) {
            if (!is_array($s)) {
                continue;
            }
            $layout = is_string($s['layout'] ?? null) && isset(self::LAYOUTS[$s['layout']]) ? $s['layout'] : '1';
            $sec = ['layout' => $layout];
            foreach (self::SECTION as $k => $opts) {
                $sec[$k] = is_string($s[$k] ?? null) && isset($opts[$s[$k]]) ? $s[$k] : (string) array_key_first($opts);
            }
            $sec['bg_image'] = $sec['bg'] === 'image' ? self::media((string) ($s['bg_image'] ?? '')) : '';
            $sec['anchor'] = preg_match('/^[a-z0-9-]{1,40}$/', (string) ($s['anchor'] ?? '')) ? (string) $s['anchor'] : '';
            $sec['columns'] = [];
            foreach (self::LAYOUTS[$layout] as $i => $_) {
                $list = $s['columns'][$i]['widgets'] ?? [];
                $widgets = [];
                foreach (array_slice(is_array($list) ? array_values($list) : [], 0, 40) as $wg) {
                    if (is_array($wg) && ($clean = self::widget($wg)) !== null) {
                        $widgets[] = $clean;
                    }
                }
                $sec['columns'][] = ['widgets' => $widgets];
            }
            $out[] = $sec;
        }
        return $out;
    }

    private static function widget(array $w): ?array
    {
        $defs = self::widgets();
        $type = is_string($w['type'] ?? null) ? $w['type'] : '';
        return isset($defs[$type]) ? ['type' => $type] + self::fields($defs[$type][1], $w) : null;
    }

    private static function fields(array $fields, array $in): array
    {
        $out = [];
        foreach ($fields as $name => $f) {
            $v = $in[$name] ?? null;
            $str = is_scalar($v) ? (string) $v : '';
            $out[$name] = match ($f[0]) {
                'text' => mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $str)), 0, 300),
                'textarea' => mb_substr(trim((string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', '', $str)), 0, 2000),
                'html' => HtmlCleaner::clean(mb_substr($str, 0, 50000)),
                'url' => self::link($str),
                'image' => self::media($str),
                'select' => isset($f[2][$str]) ? $str : (string) array_key_first($f[2]),
                'number' => max($f[2][0], min($f[2][1], is_numeric($v) ? (int) $v : min($f[2][1], 3))),
                'list' => array_map(fn ($item) => self::fields($f[2], is_array($item) ? $item : []), array_slice(is_array($v) ? array_values($v) : [], 0, 50)),
                default => '',
            };
        }
        return $out;
    }

    /** Collegamento: interno (/…, #…) oppure http(s), mailto, tel. */
    public static function link(string $url): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '//') || preg_match('/[\s"<>\\\\]/', $url)) {
            return '';
        }
        return preg_match('#^(/|\#|https?://|mailto:|tel:)#i', $url) ? mb_substr($url, 0, 500) : '';
    }

    /** Immagine della libreria media: solo /media/… senza risalite. */
    public static function media(string $src): string
    {
        $src = trim($src);
        return preg_match('#^/media/[A-Za-z0-9/_.\-]+\.(webp|jpe?g|png|gif|avif)$#i', $src) && !str_contains($src, '..') ? $src : '';
    }

    // --- Render ---------------------------------------------------------------------------------

    public static function render(array $sections): string
    {
        $html = '';
        foreach (self::sanitize($sections) as $s) {
            $html .= '<section class="b-section b-w-' . $s['width'] . ' b-bg-' . $s['bg'] . ' b-pad-' . $s['pad'] . ' b-align-' . $s['align'] . '"'
                . ($s['anchor'] !== '' ? ' id="' . e($s['anchor']) . '"' : '') . '>';
            if ($s['bg_image'] !== '') {
                $html .= '<img class="b-bg-img" src="' . e($s['bg_image']) . '" alt="" loading="lazy">';
            }
            $html .= '<div class="b-row b-l-' . $s['layout'] . ' b-v-' . $s['valign'] . '">';
            foreach ($s['columns'] as $col) {
                $html .= '<div class="b-col">' . implode('', array_map([self::class, 'renderWidget'], $col['widgets'])) . '</div>';
            }
            $html .= '</div></section>';
        }
        return $html;
    }

    public static function btn(string $label, string $url, string $style = 'primary'): string
    {
        if ($label === '' || $url === '') {
            return '';
        }
        $cls = ['link' => 'b-link', 'ghost' => 'btn btn-ghost'][$style] ?? 'btn btn-primary';
        return '<a class="' . $cls . '" href="' . e($url) . '">' . e($label) . '</a>';
    }

    public static function img(string $src, string $alt = '', string $cls = ''): string
    {
        return $src !== '' ? '<img' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ' src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy">' : '';
    }

    private static function nl(string $t): string
    {
        return nl2br(e($t), false);
    }

    private static function renderWidget(array $w): string
    {
        return match ($w['type']) {
            'heading' => $w['text'] !== '' ? '<' . $w['level'] . ' class="b-heading b-ta-' . $w['align'] . '">' . e($w['text']) . '</' . $w['level'] . '>' : '',
            'text' => $w['html'] !== '' ? '<div class="prose b-text">' . $w['html'] . '</div>' : '',
            'image' => $w['src'] === '' ? '' : '<figure class="b-image">' . ($w['url'] !== '' ? '<a href="' . e($w['url']) . '">' . self::img($w['src'], $w['alt']) . '</a>' : self::img($w['src'], $w['alt']))
                . ($w['caption'] !== '' ? '<figcaption>' . e($w['caption']) . '</figcaption>' : '') . '</figure>',
            'button' => '<p class="b-button b-ta-' . $w['align'] . '">' . self::btn($w['label'], $w['url'], $w['style']) . '</p>',
            'hero' => '<div class="b-hero b-h-' . $w['height'] . ($w['image'] !== '' ? ' has-image' : '') . '">' . self::img($w['image'], '', 'b-hero-img')
                . '<div class="b-hero-body">' . ($w['title'] !== '' ? '<h2 class="b-hero-title">' . e($w['title']) . '</h2>' : '') . ($w['text'] !== '' ? '<p class="b-hero-text">' . self::nl($w['text']) . '</p>' : '')
                . self::btn($w['label'], $w['url']) . '</div></div>',
            'slider' => self::slider($w),
            'gallery' => '<div class="b-gallery b-cols-' . $w['cols'] . '">' . implode('', array_map(fn ($i) => $i['src'] !== '' ? '<figure>' . self::img($i['src'], $i['alt']) . '</figure>' : '', $w['images'])) . '</div>',
            'cards' => '<div class="b-cards b-cols-' . $w['cols'] . '">' . implode('', array_map(fn ($c) => '<article class="b-card">' . self::img($c['image'])
                . ($c['title'] !== '' ? '<h3>' . ($c['url'] !== '' ? '<a href="' . e($c['url']) . '">' . e($c['title']) . '</a>' : e($c['title'])) . '</h3>' : '')
                . ($c['text'] !== '' ? '<p>' . self::nl($c['text']) . '</p>' : '') . '</article>', $w['items'])) . '</div>',
            'video' => self::video($w),
            'accordion' => '<div class="b-accordion">' . implode('', array_map(fn ($i) => '<details><summary>' . e($i['title']) . '</summary><div class="prose">' . $i['html'] . '</div></details>', $w['items'])) . '</div>',
            'tabs' => self::tabs($w),
            'quote' => $w['text'] === '' ? '' : '<blockquote class="b-quote"><p>' . self::nl($w['text']) . '</p>' . ($w['author'] !== '' ? '<cite>' . e($w['author']) . '</cite>' : '') . '</blockquote>',
            'posts' => self::posts($w),
            'spacer' => '<div class="b-spacer b-sp-' . $w['size'] . '" aria-hidden="true"></div>',
            'divider' => '<hr class="b-divider">',
            default => isset(self::$renderers[$w['type']]) ? (string) (self::$renderers[$w['type']])($w) : '',
        };
    }

    private static function slider(array $w): string
    {
        $slides = array_values(array_filter($w['slides'], fn ($s) => $s['image'] !== '' || $s['title'] !== ''));
        if (!$slides) {
            return '';
        }
        $n = count($slides);
        $h = '<div class="b-slider" data-slider' . ($w['autoplay'] === 'yes' ? ' data-autoplay' : '') . ' role="region" aria-roledescription="carosello" aria-label="Presentazione"><ul class="b-slides">';
        foreach ($slides as $i => $s) {
            $h .= '<li class="b-slide" aria-roledescription="slide" aria-label="' . ($i + 1) . ' di ' . $n . '">' . self::img($s['image'], $s['title'], 'b-slide-img')
                . '<div class="b-slide-body">' . ($s['title'] !== '' ? '<h3>' . e($s['title']) . '</h3>' : '') . ($s['text'] !== '' ? '<p>' . self::nl($s['text']) . '</p>' : '')
                . self::btn($s['label'], $s['url']) . '</div></li>';
        }
        return $h . '</ul>' . ($n > 1 ? '<button type="button" class="b-prev" aria-label="Slide precedente">‹</button><button type="button" class="b-next" aria-label="Slide successiva">›</button>' : '') . '</div>';
    }

    private static function tabs(array $w): string
    {
        $items = array_values(array_filter($w['items'], fn ($i) => $i['title'] !== ''));
        if (!$items) {
            return '';
        }
        $id = 'bt' . substr(md5((string) json_encode($items)), 0, 8);
        $h = '<div class="b-tabs" data-tabs><div class="b-tablist" role="tablist">';
        foreach ($items as $i => $it) {
            $h .= '<button type="button" role="tab" id="' . $id . '-t' . $i . '" aria-controls="' . $id . '-p' . $i . '" aria-selected="' . ($i ? 'false' : 'true') . '"' . ($i ? ' tabindex="-1"' : '') . '>' . e($it['title']) . '</button>';
        }
        $h .= '</div>';
        foreach ($items as $i => $it) {
            // Senza JS i pannelli restano tutti visibili, ciascuno col suo titolo.
            $h .= '<div class="b-tabpanel prose" role="tabpanel" id="' . $id . '-p' . $i . '" aria-labelledby="' . $id . '-t' . $i . '"><h3 class="b-tab-title">' . e($it['title']) . '</h3>' . $it['html'] . '</div>';
        }
        return $h . '</div>';
    }

    private static function video(array $w): string
    {
        if ($w['url'] === '') {
            return '';
        }
        $n = module('embeds') ? \GF\Modules\Embeds::normalize($w['url']) : null;
        $body = $n !== null ? \GF\Modules\Embeds::render('<figure data-embed="' . e($n) . '"></figure>') : '<p><a href="' . e($w['url']) . '" rel="noopener">' . e($w['url']) . '</a></p>';
        return '<div class="b-video">' . $body . ($w['caption'] !== '' ? '<p class="b-caption">' . e($w['caption']) . '</p>' : '') . '</div>';
    }

    private static function posts(array $w): string
    {
        if (!isset(Content::types()[$w['type']])) {
            return '';
        }
        $rows = Content::entries($w['type'], (int) $w['count']);
        if (!$rows) {
            return '';
        }
        $h = '<div class="b-posts b-posts-' . $w['layout'] . '">';
        foreach ($rows as $r) {
            $url = Content::entryUrl($r);
            $h .= '<article class="b-post">' . (!empty($r['cover_path']) ? '<a href="' . e($url) . '" tabindex="-1" aria-hidden="true">' . self::img('/media/' . $r['cover_path'], (string) ($r['cover_alt'] ?? '')) . '</a>' : '')
                . '<h3><a href="' . e($url) . '">' . e($r['title']) . '</a></h3>'
                . '<p>' . e(excerpt((string) (($r['excerpt'] ?? '') ?: $r['body']), 140)) . '</p></article>';
        }
        return $h . '</div>';
    }
}
