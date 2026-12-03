<?php
declare(strict_types=1);

namespace GF\Builder;

/** Modelli pronti per il builder: si aggiungono in coda alla pagina e si modificano come ogni altra sezione. */
final class Templates
{
    private static function s(string $layout, array $columns, array $opts = []): array
    {
        return ['layout' => $layout, 'columns' => array_map(fn ($w) => ['widgets' => $w], $columns)] + $opts;
    }

    private static function card(string $title, string $text): array
    {
        return ['image' => '', 'title' => $title, 'text' => $text, 'url' => ''];
    }

    private static function faq(string $q, string $a): array
    {
        return ['title' => $q, 'html' => '<p>' . $a . '</p>'];
    }

    public static function all(): array
    {
        $cta = self::s('1', [[
            ['type' => 'heading', 'text' => 'Parliamone', 'level' => 'h2', 'align' => 'center'],
            ['type' => 'text', 'html' => '<p>Raccontaci di cosa hai bisogno: ti rispondiamo entro un giorno lavorativo.</p>'],
            ['type' => 'button', 'label' => 'Contattaci', 'url' => '/contatti/', 'style' => 'primary', 'align' => 'center'],
        ]], ['bg' => 'brand', 'align' => 'center', 'width' => 'narrow']);

        return [
            'landing' => ['label' => 'Pagina di presentazione', 'sections' => [
                self::s('1', [[['type' => 'hero', 'title' => 'Un titolo che dice cosa offri', 'text' => 'Una frase che spiega perché sceglierti.', 'label' => 'Scopri di più', 'url' => '#servizi', 'image' => '', 'height' => 'l']]], ['width' => 'full', 'pad' => 's']),
                self::s('1', [[
                    ['type' => 'heading', 'text' => 'Cosa facciamo', 'level' => 'h2', 'align' => 'center'],
                    ['type' => 'cards', 'cols' => '3', 'items' => [self::card('Primo servizio', 'Descrizione breve.'), self::card('Secondo servizio', 'Descrizione breve.'), self::card('Terzo servizio', 'Descrizione breve.')]],
                ]], ['anchor' => 'servizi']),
                self::s('1', [[['type' => 'quote', 'text' => 'Una recensione o una frase di un cliente soddisfatto.', 'author' => 'Nome, azienda']]], ['bg' => 'soft', 'align' => 'center', 'width' => 'narrow']),
                $cta,
            ]],
            'about' => ['label' => 'Chi siamo', 'sections' => [
                self::s('1-1', [
                    [['type' => 'heading', 'text' => 'La nostra storia', 'level' => 'h2', 'align' => 'left'], ['type' => 'text', 'html' => '<p>Come è nato il progetto, chi ci lavora e cosa ci guida.</p>']],
                    [['type' => 'image', 'src' => '', 'alt' => '', 'caption' => '', 'url' => '']],
                ], ['valign' => 'center']),
                self::s('1-1-1', [
                    [['type' => 'heading', 'text' => 'Qualità', 'level' => 'h3', 'align' => 'left'], ['type' => 'text', 'html' => '<p>Un valore in cui crediamo.</p>']],
                    [['type' => 'heading', 'text' => 'Trasparenza', 'level' => 'h3', 'align' => 'left'], ['type' => 'text', 'html' => '<p>Un valore in cui crediamo.</p>']],
                    [['type' => 'heading', 'text' => 'Vicinanza', 'level' => 'h3', 'align' => 'left'], ['type' => 'text', 'html' => '<p>Un valore in cui crediamo.</p>']],
                ], ['bg' => 'soft']),
            ]],
            'services' => ['label' => 'Servizi con domande frequenti', 'sections' => [
                self::s('1', [[
                    ['type' => 'heading', 'text' => 'Servizi', 'level' => 'h2', 'align' => 'left'],
                    ['type' => 'tabs', 'items' => [self::faq('Consulenza', 'Cosa comprende.'), self::faq('Realizzazione', 'Cosa comprende.'), self::faq('Assistenza', 'Cosa comprende.')]],
                ]]),
                self::s('1', [[
                    ['type' => 'heading', 'text' => 'Domande frequenti', 'level' => 'h2', 'align' => 'left'],
                    ['type' => 'accordion', 'items' => [self::faq('Quanto costa?', 'Dipende dal progetto: chiedi un preventivo.'), self::faq('Quanto tempo serve?', 'Di solito da due a sei settimane.')]],
                ]], ['width' => 'narrow']),
                $cta,
            ]],
            'gallery' => ['label' => 'Galleria con slider', 'sections' => [
                self::s('1', [[['type' => 'slider', 'autoplay' => 'yes', 'slides' => [
                    ['image' => '', 'title' => 'Prima immagine', 'text' => '', 'label' => '', 'url' => ''],
                    ['image' => '', 'title' => 'Seconda immagine', 'text' => '', 'label' => '', 'url' => ''],
                ]]]], ['width' => 'full', 'pad' => 's']),
                self::s('1', [[['type' => 'gallery', 'cols' => '3', 'images' => [['src' => '', 'alt' => ''], ['src' => '', 'alt' => ''], ['src' => '', 'alt' => '']]]]]),
            ]],
            'cta' => ['label' => 'Invito all’azione', 'sections' => [$cta]],
        ];
    }
}
