<?php
declare(strict_types=1);

namespace GF\Admin;

use GF\Core\HtmlCleaner;

/**
 * Form generato dalla struttura dei dati JSON di una pagina (o impostazione).
 * La struttura salvata fa da schema: in parse() vengono accettate solo le chiavi già esistenti.
 *  - stringa            → campo testo / area di testo / editor visuale (chiavi HTML)
 *  - lista di stringhe  → area di testo, un elemento per riga
 *  - lista di oggetti   → gruppo ripetibile (riordinabile, eliminabile, con un elemento vuoto per aggiungere)
 */
final class StructuredForm
{
    private const HTML_KEYS = ['intro', 'about', 'text_html', 'mission'];
    private const LABELS = [
        'eyebrow' => 'Etichetta sopra il titolo', 'headline' => 'Titolo (una riga per linea)', 'lead' => 'Sottotitolo', 'about_title' => 'Titolo sezione "In breve"',
        'about' => 'Testo "In breve"', 'blog_intro' => 'Introduzione blog', 'cv_title' => 'Titolo banda CV', 'cv_text' => 'Testo banda CV',
        'contact_title' => 'Titolo contatti', 'contact_text' => 'Testo contatti', 'mission_title' => 'Titolo missione', 'mission' => 'Missione e filosofia',
        'collab_title' => 'Titolo invito a collaborare', 'collab_text' => 'Testo invito a collaborare', 'support_title' => 'Titolo sostegno', 'support_text' => 'Testo sostegno', 'intro' => 'Introduzione', 'facts' => 'Dati personali',
        'education' => 'Formazione', 'courses' => 'Corsi', 'awards' => 'Premi', 'skills' => 'Competenze (una per riga)', 'software' => 'Software',
        'tech' => 'Tecnologie', 'documents' => 'Documenti', 'groups' => 'Gruppi', 'items' => 'Elementi', 'label' => 'Etichetta', 'value' => 'Valore',
        'period' => 'Periodo', 'title' => 'Titolo', 'detail' => 'Dettaglio', 'school' => 'Istituto', 'year' => 'Anno', 'group' => 'Gruppo',
        'description' => 'Descrizione', 'file' => 'File (percorso in /media)', 'name' => 'Nome', 'license' => 'Licenza', 'text' => 'Testo', 'url' => 'URL',
        'explore' => 'Card «esplora»', 'button' => 'Testo del pulsante', 'image' => 'Immagine (percorso in /media)', 'spotify' => 'Show su Spotify (link, facoltativo)',
    ];

    public static function label(string $key): string
    {
        return self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', $key));
    }

    private static function isHtml(string $key, string $value): bool
    {
        return in_array($key, self::HTML_KEYS, true) || preg_match('#^\s*<(p|h\d|ul|ol)\b#', $value) === 1;
    }

    private static function isStringList(array $v): bool
    {
        return array_is_list($v) && $v !== [] && !array_filter($v, fn ($x) => !is_string($x));
    }

    private static function isObjectList(array $v): bool
    {
        return array_is_list($v) && $v !== [] && !array_filter($v, fn ($x) => !is_array($x) || array_is_list($x));
    }

    public static function render(array $data, string $prefix = 'data'): string
    {
        $html = '';
        foreach ($data as $key => $value) {
            $name = $prefix . '[' . $key . ']';
            $label = e(self::label((string) $key));
            if (is_string($value) || is_int($value) || $value === null) {
                $value = (string) $value;
                if (self::isHtml((string) $key, $value)) {
                    $html .= "<label class=\"field full\">$label<textarea name=\"$name\" data-editor rows=\"6\" aria-label=\"$label\">" . e($value) . '</textarea></label>';
                } elseif (mb_strlen($value) > 90) {
                    $html .= "<label class=\"field full\">$label<textarea name=\"$name\" rows=\"3\">" . e($value) . '</textarea></label>';
                } else {
                    $html .= "<label class=\"field\">$label<input name=\"$name\" value=\"" . e($value) . '"></label>';
                }
            } elseif (is_array($value) && self::isStringList($value)) {
                $html .= "<label class=\"field full\">$label<textarea name=\"{$name}[__lines]\" rows=\"" . min(12, count($value) + 1) . '">' . e(implode("\n", $value)) . '</textarea></label>';
            } elseif (is_array($value) && self::isObjectList($value)) {
                $html .= "<fieldset class=\"repeat full\"><legend>$label</legend><div class=\"repeat-items\">";
                $template = self::blank($value[0]);
                foreach ([...$value, $template] as $i => $item) {
                    $isNew = $i === count($value);
                    $html .= '<div class="repeat-item' . ($isNew ? ' is-new' : '') . '"><div class="repeat-tools">'
                        . '<span class="mono">' . ($isNew ? '+ Nuovo' : sprintf('%02d', $i + 1)) . '</span>'
                        . ($isNew ? '' : '<button type="button" data-move="-1" aria-label="Sposta su">↑</button><button type="button" data-move="1" aria-label="Sposta giù">↓</button>'
                            . '<label class="del"><input type="checkbox" name="' . $name . '[' . $i . '][__delete]" value="1"> Elimina</label>')
                        . '</div><div class="grid">' . self::render($item, $name . '[' . $i . ']') . '</div></div>';
                }
                $html .= '</div></fieldset>';
            } elseif (is_array($value)) {
                $html .= "<fieldset class=\"repeat full\"><legend>$label</legend><div class=\"grid\">" . self::render($value, $name) . '</div></fieldset>';
            }
        }
        return $html;
    }

    private static function blank(array $shape): array
    {
        $out = [];
        foreach ($shape as $k => $v) {
            $out[$k] = is_array($v) ? (self::isObjectList($v) ? [self::blank($v[0])] : (self::isStringList($v) ? [''] : self::blank($v))) : '';
        }
        return $out;
    }

    public static function parse(mixed $posted, array $shape): array
    {
        $posted = is_array($posted) ? $posted : [];
        $out = [];
        foreach ($shape as $key => $s) {
            $p = $posted[$key] ?? null;
            if (is_array($s) && self::isStringList($s)) {
                $lines = is_array($p) ? (string) ($p['__lines'] ?? '') : '';
                $out[$key] = array_values(array_filter(array_map('trim', preg_split('/\R/', $lines)), 'strlen'));
            } elseif (is_array($s) && self::isObjectList($s)) {
                $items = [];
                foreach (is_array($p) ? $p : [] as $item) {
                    if (!is_array($item) || !empty($item['__delete'])) {
                        continue;
                    }
                    $parsed = self::parse($item, self::blank($s[0]));
                    if (self::hasContent($parsed)) {
                        $items[] = $parsed;
                    }
                }
                $out[$key] = $items;
            } elseif (is_array($s)) {
                $out[$key] = self::parse($p, $s);
            } else {
                $v = is_string($p) ? trim($p) : '';
                $out[$key] = self::cleanValue((string) $key, $v, self::isHtml((string) $key, (string) $s));
            }
        }
        return $out;
    }

    private static function cleanValue(string $key, string $v, bool $html): string
    {
        if ($html) {
            return HtmlCleaner::clean($v);
        }
        $v = strip_tags($v);
        return $key === 'url' ? safe_url($v) : $v;
    }

    /** Ripulisce dati JSON di provenienza non verificata (es. backup): stesse regole di parse(), senza schema. */
    public static function sanitize(array $data): array
    {
        $out = [];
        foreach ($data as $key => $v) {
            if (is_array($v)) {
                $out[$key] = self::sanitize($v);
            } elseif (is_string($v)) {
                $out[$key] = self::cleanValue((string) $key, $v, self::isHtml((string) $key, $v));
            } elseif (is_int($v) || is_float($v) || is_bool($v) || $v === null) {
                $out[$key] = $v;
            }
        }
        return $out;
    }

    /**
     * Aggiornamento da JSON (API): le chiavi assenti restano invariate, poi vale la stessa validazione del form
     * (solo chiavi già presenti nella struttura, HTML ripulito, testo senza tag).
     */
    public static function fromJson(array $input, array $current): array
    {
        return self::parse(self::toPosted(array_replace($current, array_intersect_key($input, $current)), $current), $current);
    }

    private static function toPosted(array $values, array $shape): array
    {
        $out = [];
        foreach ($shape as $key => $s) {
            $v = $values[$key] ?? null;
            if (is_array($s) && self::isStringList($s)) {
                $out[$key] = ['__lines' => is_array($v) ? implode("\n", array_map(fn ($x) => str_replace(["\r", "\n"], ' ', is_scalar($x) ? (string) $x : ''), $v)) : ''];
            } elseif (is_array($s) && self::isObjectList($s)) {
                $out[$key] = is_array($v) ? array_map(fn ($item) => is_array($item) ? self::toPosted($item, self::blank($s[0])) : [], array_values($v)) : [];
            } elseif (is_array($s)) {
                $out[$key] = self::toPosted(is_array($v) ? array_replace($s, $v) : $s, $s);
            } else {
                $out[$key] = is_scalar($v) ? (string) $v : '';
            }
        }
        return $out;
    }

    private static function hasContent(array $a): bool
    {
        foreach ($a as $v) {
            if (is_array($v) ? self::hasContent($v) : trim((string) $v) !== '') {
                return true;
            }
        }
        return false;
    }
}
