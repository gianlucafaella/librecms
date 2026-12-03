<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\HtmlCleaner;

/**
 * Modulo footnotes: note a piè di pagina e bibliografia strutturata (Chicago 17ª ed., author-date).
 *
 * Nel corpo una nota è un segnaposto <sup data-note="ID"></sup> (inserito dall'editor). Testi delle note e riferimenti
 * stanno in entries.data: notes = [{id, text, ref}], refs = [{id, kind, authors, year, title, container, ...}].
 * In pubblicazione le note sono numerate nell'ordine in cui compaiono, con link di andata e ritorno;
 * la bibliografia segue l'ordine di prima citazione (poi i riferimenti non citati, nell'ordine dato).
 */
final class Footnotes
{
    public const ID = '/^[A-Za-z0-9-]{1,64}$/';
    public const KINDS = ['book' => 'Libro', 'chapter' => 'Capitolo in volume', 'article' => 'Articolo in rivista', 'web' => 'Pagina web',
        'film' => 'Film / opera audiovisiva', 'other' => 'Altro'];
    private const REF_FIELDS = ['kind', 'authors', 'year', 'title', 'container', 'editors', 'publisher', 'place', 'volume', 'issue', 'pages', 'url', 'accessed', 'extra'];
    private const MAX = 300;

    /** Normalizza note e riferimenti ricevuti dal form o dall'API (valori non validi scartati, testo note sanificato). */
    public static function fromInput(array $raw): array
    {
        $out = [];
        $refs = [];
        foreach (array_slice(is_array($raw['refs'] ?? null) ? $raw['refs'] : [], 0, self::MAX) as $r) {
            if (!is_array($r) || !empty($r['delete'])) {
                continue;
            }
            $ref = ['id' => is_string($r['id'] ?? null) && preg_match(self::ID, $r['id']) ? $r['id'] : 'r' . bin2hex(random_bytes(4))];
            foreach (self::REF_FIELDS as $k) {
                $v = is_scalar($r[$k] ?? null) ? trim(strip_tags((string) $r[$k])) : '';
                if ($v !== '') {
                    $ref[$k] = mb_substr($v, 0, 1000);
                }
            }
            $ref['kind'] = isset(self::KINDS[$ref['kind'] ?? '']) ? $ref['kind'] : 'other';
            if (isset($ref['url']) && !preg_match('#^https?://#i', $ref['url'])) {
                unset($ref['url']);
            }
            if (!isset($ref['title']) && !isset($ref['authors']) && !isset($ref['extra'])) {
                continue; // riga vuota
            }
            $refs[] = $ref + ['sort' => (int) ($r['sort'] ?? count($refs))];
        }
        usort($refs, fn ($a, $b) => $a['sort'] <=> $b['sort']);
        $refs = array_map(function ($r) { unset($r['sort']); return $r; }, $refs);
        $refIds = array_column($refs, 'id');

        $notes = [];
        foreach (array_slice(is_array($raw['notes'] ?? null) ? $raw['notes'] : [], 0, self::MAX, true) as $key => $n) {
            $id = is_array($n) && is_string($n['id'] ?? null) ? $n['id'] : (string) $key;
            if (!is_array($n) || !preg_match(self::ID, $id)) {
                continue;
            }
            $text = self::cleanInline((string) ($n['text'] ?? ''));
            $ref = in_array($n['ref'] ?? null, $refIds, true) ? $n['ref'] : null;
            if ($text === '' && $ref === null) {
                continue;
            }
            $notes[] = array_filter(['id' => $id, 'text' => $text, 'ref' => $ref], fn ($v) => $v !== null && $v !== '');
        }
        if ($notes) {
            $out['notes'] = $notes;
        }
        if ($refs) {
            $out['refs'] = $refs;
        }
        return $out;
    }

    /** Testo di nota: solo formattazione in linea e link sicuri. */
    public static function cleanInline(string $html): string
    {
        $clean = HtmlCleaner::clean('<p>' . $html . '</p>');
        $clean = strip_tags($clean, '<a><em><i><strong><b><code><sub><sup><br>');
        return mb_substr(trim($clean), 0, 5000);
    }

    /** Id delle note nell'ordine in cui compaiono nel corpo. */
    public static function order(string $body): array
    {
        preg_match_all('/<sup data-note="([A-Za-z0-9-]{1,64})"><\/sup>/', $body, $m);
        return array_values(array_unique($m[1]));
    }

    /**
     * Corpo pronto per la pubblicazione: segnaposto numerati + elenco note + bibliografia.
     * Segnaposto senza nota corrispondente vengono rimossi.
     */
    public static function render(string $body, array $data): string
    {
        $notes = [];
        foreach ((array) ($data['notes'] ?? []) as $n) {
            if (is_array($n) && isset($n['id'])) {
                $notes[$n['id']] = $n;
            }
        }
        $refs = [];
        foreach ((array) ($data['refs'] ?? []) as $r) {
            if (is_array($r) && isset($r['id'])) {
                $refs[$r['id']] = $r;
            }
        }
        $num = [];
        $seen = [];
        $body = preg_replace_callback('/<sup data-note="([A-Za-z0-9-]{1,64})"><\/sup>/', function ($m) use ($notes, &$num, &$seen) {
            $id = $m[1];
            if (!isset($notes[$id])) {
                return '';
            }
            $n = $num[$id] ??= count($num) + 1;
            $seen[$id] = ($seen[$id] ?? 0) + 1;
            $refId = 'fnref-' . $n . ($seen[$id] > 1 ? '-' . $seen[$id] : '');
            return '<sup class="fn" id="' . $refId . '"><a href="#fn-' . $n . '" role="doc-noteref" aria-label="Nota ' . $n . '">' . $n . '</a></sup>';
        }, $body);

        $out = $body;
        if ($num) {
            $out .= '<section class="footnotes" role="doc-endnotes" aria-labelledby="fn-title"><h2 id="fn-title">Note</h2><ol>';
            foreach ($num as $id => $n) {
                $note = $notes[$id];
                $text = $note['text'] ?? '';
                if ($text === '' && isset($note['ref'], $refs[$note['ref']])) {
                    $text = e(self::shortCitation($refs[$note['ref']]));
                }
                $out .= '<li id="fn-' . $n . '" role="doc-endnote">' . $text . ' <a href="#fnref-' . $n . '" role="doc-backlink" aria-label="Torna al testo della nota ' . $n . '">↩</a></li>';
            }
            $out .= '</ol></section>';
        }
        if ($refs) {
            // Ordine di prima citazione (tramite le note), poi i riferimenti non citati.
            $ordered = [];
            foreach (array_keys($num) as $id) {
                $rid = $notes[$id]['ref'] ?? null;
                if ($rid !== null && isset($refs[$rid])) {
                    $ordered[$rid] = $refs[$rid];
                }
            }
            $ordered += $refs;
            $out .= '<section class="bibliography" aria-labelledby="bib-title"><h2 id="bib-title">Bibliografia</h2><ul>';
            foreach ($ordered as $r) {
                $out .= '<li>' . self::chicago($r) . '</li>';
            }
            $out .= '</ul></section>';
        }
        return $out;
    }

    /** "Cognome, Nome; Cognome, Nome" → [[cognome, nome], ...] */
    private static function people(string $s): array
    {
        $list = [];
        foreach (array_filter(array_map('trim', explode(';', $s)), 'strlen') as $p) {
            $parts = array_map('trim', explode(',', $p, 2));
            $list[] = [$parts[0], $parts[1] ?? ''];
        }
        return $list;
    }

    /** Elenco autori Chicago: primo invertito, gli altri in ordine naturale; oltre dieci → primi sette + et al. */
    private static function authorList(string $s): string
    {
        $p = self::people($s);
        if (!$p) {
            return '';
        }
        $etal = count($p) > 10;
        if ($etal) {
            $p = array_slice($p, 0, 7);
        }
        $names = [];
        foreach ($p as $i => [$last, $first]) {
            $names[] = $i === 0 ? ($first !== '' ? "$last, $first" : $last) : trim("$first $last");
        }
        if ($etal) {
            return implode(', ', $names) . ', et al.';
        }
        if (count($names) === 1) {
            return $names[0];
        }
        $lastName = array_pop($names);
        return implode(', ', $names) . (count($names) > 1 ? ',' : '') . ' e ' . $lastName;
    }

    /** Citazione breve per la nota: (Cognome Anno) → "Cognome Anno". */
    public static function shortCitation(array $r): string
    {
        $p = self::people((string) ($r['authors'] ?? ''));
        $who = match (true) {
            !$p => (string) ($r['title'] ?? ''),
            count($p) === 1 => $p[0][0],
            count($p) <= 3 => implode(', ', array_column(array_slice($p, 0, -1), 0)) . ' e ' . end($p)[0],
            default => $p[0][0] . ' et al.',
        };
        return trim($who . ' ' . ($r['year'] ?? 's.d.'));
    }

    /** Voce di bibliografia in stile Chicago 17ª ed. (author-date), adattata all'italiano. HTML con escaping. */
    public static function chicago(array $r): string
    {
        $t = fn (string $k) => e((string) ($r[$k] ?? ''));
        $has = fn (string $k) => isset($r[$k]) && $r[$k] !== '';
        $parts = [];
        $authors = self::authorList((string) ($r['authors'] ?? ''));
        $year = $has('year') ? $t('year') : 's.d.';
        $title = $t('title');
        $kind = $r['kind'] ?? 'other';
        $italicTitle = in_array($kind, ['book', 'film', 'other'], true);

        if ($authors !== '') {
            $parts[] = e($authors) . '.';
            $parts[] = $year . '.';
            if ($title !== '') {
                $parts[] = $italicTitle ? "<em>$title</em>." : "«{$title}».";
            }
        } else {
            // Senza autore la voce inizia dal titolo.
            if ($title !== '') {
                $parts[] = $italicTitle ? "<em>$title</em>." : "«{$title}».";
            }
            $parts[] = $year . '.';
        }
        switch ($kind) {
            case 'chapter':
                $in = $has('container') ? 'In <em>' . $t('container') . '</em>' : '';
                $in .= $has('editors') ? ', a cura di ' . $t('editors') : '';
                $in .= $has('pages') ? ', ' . $t('pages') : '';
                if ($in !== '') {
                    $parts[] = $in . '.';
                }
                break;
            case 'article':
                if ($has('container')) {
                    $s = '<em>' . $t('container') . '</em>';
                    $s .= $has('volume') ? ' ' . $t('volume') : '';
                    $s .= $has('issue') ? ' (' . $t('issue') . ')' : '';
                    $s .= $has('pages') ? ': ' . $t('pages') : '';
                    $parts[] = $s . '.';
                }
                break;
            case 'web':
                if ($has('container')) {
                    $parts[] = '<em>' . $t('container') . '</em>.';
                }
                if ($has('accessed')) {
                    $parts[] = 'Consultato ' . e(self::itDate((string) $r['accessed'])) . '.';
                }
                break;
            default:
                if ($has('container')) {
                    $parts[] = $t('container') . '.';
                }
        }
        if (in_array($kind, ['book', 'chapter', 'film', 'other'], true) && ($has('place') || $has('publisher'))) {
            $parts[] = ($has('place') && $has('publisher') ? $t('place') . ': ' . $t('publisher') : $t('place') . $t('publisher')) . '.';
        }
        if ($has('extra')) {
            $parts[] = $t('extra') . (preg_match('/[.!?]$/u', (string) $r['extra']) ? '' : '.');
        }
        if ($has('url')) {
            $u = e((string) $r['url']);
            $parts[] = '<a href="' . $u . '" rel="noopener">' . $u . '</a>.';
        }
        return implode(' ', $parts);
    }

    private static function itDate(string $date): string
    {
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        $m = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
        return (int) date('j', $ts) . ' ' . $m[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    }
}
