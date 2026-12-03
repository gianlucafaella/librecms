<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Repositories\Content;
use GF\Repositories\Settings;

/**
 * Modulo menu: menu principale modificabile dal pannello (voci con etichetta, indirizzo e un livello di sottovoci;
 * una voce può elencare in automatico tutte le categorie del blog).
 * Salvato in gf_settings.menu; finché non viene salvato si usano le pagine con «Nel menu».
 */
final class Menu
{
    private const MAX_ROWS = 60;

    /**
     * Menu per il sito: le voci con «auto» (tutte le categorie) ricevono come tendina le categorie attuali,
     * con le sottocategorie a depth 1.
     * @return list<array{label: string, url: string, children: list<array{label: string, url: string, depth?: int}>}>
     */
    public static function items(): array
    {
        $items = self::saved();
        foreach ($items as &$it) {
            if (!empty($it['auto']) && module('homesections')) {
                $it['children'] = Categories::menuChildren();
            }
        }
        return $items;
    }

    /** Menu salvato così com'è (per il pannello); se non è mai stato salvato, le pagine con «Nel menu». */
    public static function saved(): array
    {
        $saved = Settings::json('menu');
        if ($saved) {
            return $saved;
        }
        return array_map(fn ($p) => ['label' => $p['title'], 'url' => '/' . $p['slug'] . '/', 'children' => []], Content::menu());
    }

    /** Indirizzo ammesso: percorso interno ("/…") o URL http(s). Vuoto solo per una voce con sottovoci. */
    public static function validUrl(string $url): bool
    {
        return (bool) preg_match('#^(/(?!/)[^\s<>"]*|https?://[^\s<>"]+)$#', $url);
    }

    /**
     * Righe del form [ ['label', 'url', 'sort', 'sub'] ] → [voci, errori].
     * Ordine per numero (a parità, ordine delle righe); «sottovoce» la aggancia alla voce principale che la precede.
     */
    public static function fromInput(mixed $rows): array
    {
        $list = [];
        foreach (array_slice(is_array($rows) ? $rows : [], 0, self::MAX_ROWS) as $i => $r) {
            if (!is_array($r)) {
                continue;
            }
            $label = trim(strip_tags(is_string($r['label'] ?? null) ? $r['label'] : ''));
            $url = trim(is_string($r['url'] ?? null) ? $r['url'] : '');
            if ($label === '' && $url === '') {
                continue;
            }
            $list[] = ['label' => mb_substr($label, 0, 60), 'url' => mb_substr($url, 0, 300), 'sort' => (int) ($r['sort'] ?? 0), 'sub' => !empty($r['sub']), 'auto' => !empty($r['auto']), 'i' => (int) $i];
        }
        usort($list, fn ($a, $b) => [$a['sort'], $a['i']] <=> [$b['sort'], $b['i']]);

        $items = [];
        $errors = [];
        foreach ($list as $r) {
            $name = $r['label'] !== '' ? "«{$r['label']}»" : 'Una voce';
            if ($r['label'] === '') {
                $errors[] = "La voce con indirizzo {$r['url']} non ha un’etichetta.";
                continue;
            }
            if ($r['url'] !== '' && !self::validUrl($r['url'])) {
                $errors[] = "$name: l’indirizzo deve iniziare con / (pagina del sito) o con https://.";
                continue;
            }
            $entry = ['label' => $r['label'], 'url' => $r['url']];
            if ($r['sub'] && $items) {
                if ($r['url'] === '') {
                    $errors[] = "$name: una sottovoce deve avere un indirizzo.";
                    continue;
                }
                $items[array_key_last($items)]['children'][] = $entry;
            } else {
                $items[] = $entry + ['children' => []] + ($r['auto'] ? ['auto' => true] : []);
            }
        }
        foreach ($items as $it) {
            if ($it['url'] === '' && !$it['children'] && empty($it['auto'])) {
                $errors[] = "«{$it['label']}»: indica un indirizzo oppure aggiungi delle sottovoci.";
            }
        }
        return [$items, $errors];
    }

    /** Indirizzi suggeriti nel pannello: pagine pubblicate, archivi di categoria, sezioni dei moduli. */
    public static function suggestions(): array
    {
        $out = [];
        foreach (\GF\Core\Database::all("SELECT slug, title FROM gf_pages WHERE status = 'published' ORDER BY title") as $p) {
            $out[$p['slug'] === 'home' ? '/' : '/' . $p['slug'] . '/'] = $p['title'];
        }
        if (module('homesections')) {
            foreach (Categories::all() as $t) {
                $out['/category/' . $t['slug'] . '/'] = 'Categoria: ' . $t['name'];
            }
        }
        if (module('supporters')) {
            $out['/sostenitori/'] = 'Sostenitori';
        }
        return $out;
    }
}
