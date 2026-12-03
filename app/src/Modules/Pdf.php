<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Repositories\Settings;

/**
 * Modulo pdf: versione PDF di un contenuto pubblicato con impaginazione standard
 * (intestazione con logo, titoli numerati, note, bibliografia, "pagina X di Y", licenza a piè di pagina).
 * Libreria mPDF in app/vendor (fornita dal profilo del sito). Il PDF è in cache finché il contenuto non cambia.
 */
final class Pdf
{
    /** PDF del contenuto (dalla cache se aggiornato). */
    public static function forEntry(array $entry, array $authors): string
    {
        $dir = STORAGE_PATH . '/cache/pdf';
        // Nella chiave anche la versione del CMS e il logo: dopo un aggiornamento del modello o del logo i PDF si rigenerano.
        $logo = self::asset('img/logo.png');
        $key = $entry['id'] . '-' . substr(hash('sha256', $entry['updated_at'] . $entry['body'] . $entry['data'] . json_encode($authors) . Settings::get('site_name')
            . GF_VERSION . ($logo ? hash_file('sha256', $logo) : '')), 0, 16);
        $file = "$dir/$key.pdf";
        if (is_file($file)) {
            return (string) file_get_contents($file);
        }
        $pdf = self::build($entry, $authors);
        @mkdir($dir, 0700, true);
        foreach (glob("$dir/{$entry['id']}-*.pdf") ?: [] as $old) {
            @unlink($old); // versioni precedenti dello stesso contenuto
        }
        file_put_contents($file, $pdf, LOCK_EX);
        return $pdf;
    }

    public static function build(array $entry, array $authors): string
    {
        self::autoload();
        $data = json_data($entry['data']);
        $body = (string) $entry['body'];
        // Video e audio: nel PDF diventano un collegamento.
        $body = (string) preg_replace_callback('#<figure data-embed="([^"]+)"></figure>#', function ($m) {
            $n = Embeds::normalize($m[1]);
            if ($n === null) {
                return '';
            }
            [$p, $id] = explode(':', $n, 2);
            $u = match ($p) {
                'youtube' => "https://www.youtube.com/watch?v=$id",
                'vimeo' => "https://vimeo.com/$id",
                'spotify' => "https://open.spotify.com/$id",
                'soundcloud' => "https://soundcloud.com/$id",
                default => url($id),
            };
            return '<p class="media-link">▶ Contenuto multimediale: <a href="' . e($u) . '">' . e($u) . '</a></p>';
        }, $body);
        if (module('footnotes')) {
            $body = Footnotes::render($body, $data);
            $body = (string) preg_replace('# <a href="\#fnref-[^"]+" role="doc-backlink"[^>]*>↩</a>#u', '', $body); // su carta non servono
        }
        // Titoli di sezione numerati come nel modello (1. progetto.).
        $n = 0;
        $body = (string) preg_replace_callback('#<h2([^>]*)>#', function ($m) use (&$n) {
            return '<h2' . $m[1] . '>' . ++$n . '.&nbsp; ';
        }, $body);
        // Immagini della libreria: percorso su disco (mPDF non scarica nulla dalla rete).
        $body = (string) preg_replace_callback('#<img([^>]*?) src="/media/([^"]+)"#', function ($m) {
            $path = realpath(PUBLIC_PATH . '/media/' . html_entity_decode($m[2]));
            return $path && str_starts_with($path, realpath(PUBLIC_PATH . '/media')) ? '<img' . $m[1] . ' src="' . e($path) . '"' : '<img' . $m[1];
        }, $body);

        $site = Settings::get('site_name');
        $names = $authors ? array_column($authors, 'name') : [$site];
        $year = date('Y', strtotime($entry['published_at']));
        $license = mb_strtoupper($site . ' © ' . $year . (isset(SITE['license']) ? ' ' . SITE['license'] : '') . ' - ' . implode(', ', $names));
        $logo = self::asset('img/logo.png');
        $link = url(\GF\Repositories\Content::entryUrl($entry));

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => STORAGE_PATH . '/tmp/mpdf',
            'margin_left' => 20, 'margin_right' => 20, 'margin_top' => 34, 'margin_bottom' => 30, 'margin_header' => 8, 'margin_footer' => 8,
            'default_font' => 'freeserif', 'useSubstitutions' => false, 'jSWord' => 1, // giustificato solo tra parole, senza spaziare le lettere
            'fontdata' => ['freeserif' => ['R' => 'FreeSerif.ttf', 'B' => 'FreeSerifBold.ttf', 'I' => 'FreeSerifItalic.ttf', 'BI' => 'FreeSerifBoldItalic.ttf']],
            'sans_fonts' => [], 'mono_fonts' => [], 'serif_fonts' => ['freeserif'],
        ]);
        $mpdf->SetTitle($entry['title']);
        $mpdf->SetAuthor(implode(', ', $names));
        $mpdf->SetCreator($site);
        $mpdf->SetHTMLHeader('<div class="hdr">' . ($logo ? '<img src="' . e($logo) . '" height="13mm">' : e($site)) . '</div>');
        $mpdf->SetHTMLFooter('<div class="ftr-page">pagina {PAGENO} di {nbpg}</div><div class="ftr-lic">' . e($license) . '</div>');
        $mpdf->WriteHTML(self::css(), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML('<h1 class="title">' . e($entry['title']) . '</h1>'
            . '<p class="meta"><strong>' . e(preg_replace('#^https?://#', '', rtrim(url('/'), '/'))) . '</strong><br>'
            . e(implode(', ', $names)) . ' — ' . e(format_date($entry['published_at'])) . '<br><a href="' . e($link) . '">' . e($link) . '</a></p>'
            . ($entry['excerpt'] ? '<p class="excerpt">' . e($entry['excerpt']) . '</p>' : '')
            . '<div class="body">' . $body . '</div>', \Mpdf\HTMLParserMode::HTML_BODY);
        return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    private static function css(): string
    {
        return 'body, p, li, td, th, a, code, pre, blockquote, sup, h1, h2, h3, h4 { font-family: freeserif; }
            body { font-size: 11.5pt; line-height: 1.45; color: #000; }
            .hdr { border-bottom: 0.6pt solid #000; padding-bottom: 2mm; }
            .ftr-page { border-top: 0.6pt solid #000; padding-top: 2mm; text-align: right; font-size: 11pt; }
            .ftr-lic { text-align: center; font-size: 6.5pt; margin-top: 4mm; }
            h1.title { font-size: 26pt; font-weight: bold; margin: 0 0 3mm; }
            .meta { font-size: 12pt; margin: 0 0 8mm; }
            .meta a { color: #000; text-decoration: none; font-size: 9.5pt; }
            .excerpt { font-style: italic; margin-bottom: 6mm; }
            .body p { text-align: justify; margin: 0 0 3mm; }
            h2 { color: #FF3131; font-weight: normal; font-size: 17pt; margin: 7mm 0 3mm; }
            h3 { font-size: 13pt; margin: 5mm 0 2mm; }
            h4 { font-size: 12pt; margin: 4mm 0 2mm; }
            a { color: #D21F1F; }
            blockquote { margin: 3mm 0 3mm 10mm; }
            img { margin: 3mm 0; }
            figcaption { text-align: center; font-size: 10pt; }
            sup.fn a { text-decoration: none; font-size: 8pt; }
            .footnotes, .bibliography { font-size: 10pt; }
            .bibliography ul { list-style: none; margin: 0; padding: 0; }
            .bibliography li { margin-bottom: 2mm; }
            pre, code { font-size: 9.5pt; }
            table { border-collapse: collapse; } th, td { border-bottom: 0.4pt solid #999; padding: 1.5mm; }';
    }

    /** File dell'asset (overlay del sito in sviluppo, altrimenti public/assets). */
    private static function asset(string $rel): ?string
    {
        foreach ([SITE_OVERLAY ? SITE_OVERLAY . '/public/assets/' . $rel : null, PUBLIC_PATH . '/assets/' . $rel] as $f) {
            if ($f && is_file($f)) {
                return $f;
            }
        }
        return null;
    }

    /** La libreria mPDF è presente (in app/vendor o nel profilo del sito)? LibreCMS non la include: va aggiunta a parte. */
    public static function available(): bool
    {
        return class_exists(\Mpdf\Mpdf::class, false) || is_file(APP_PATH . '/vendor/autoload.php')
            || (SITE_OVERLAY && is_file(SITE_OVERLAY . '/app/vendor/autoload.php'));
    }

    private static function autoload(): void
    {
        if (class_exists(\Mpdf\Mpdf::class)) {
            return;
        }
        $f = APP_PATH . '/vendor/autoload.php';
        if (!is_file($f) && SITE_OVERLAY) {
            $f = SITE_OVERLAY . '/app/vendor/autoload.php';
        }
        require $f;
    }
}
