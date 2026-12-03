<?php
declare(strict_types=1);

namespace GF\Services;

use GF\Controllers\Admin\Base;
use GF\Core\Audit;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\HtmlCleaner;

/** Validazione e salvataggio delle pagine: condiviso da area admin e API. */
final class PageService
{
    /** Pagine di sistema: lo slug è fisso perché legato al routing e agli URL WordPress. */
    public const SYSTEM = ['home', 'profilo', 'cv', 'portfolio', 'progetti', 'blog', 'download', 'contatti'];

    /**
     * @param array $in valori normalizzati; 'data' già validato sulla struttura esistente; 'body' presente solo se va aggiornato
     * @return array{0: array, 1: string[]}
     */
    public static function validate(array $page, array $in): array
    {
        $errors = [];
        $s = fn (string $k) => trim((string) ($in[$k] ?? ''));
        $title = strip_tags($s('title'));
        $slug = in_array($page['slug'], self::SYSTEM, true) ? $page['slug'] : Base::slugify($s('slug') ?: $title);
        if ($title === '') {
            $errors[] = 'Il titolo è obbligatorio.';
        }
        if ($slug === '' || DB::value('SELECT id FROM gf_pages WHERE slug = ? AND id <> ?', [$slug, $page['id']])) {
            $errors[] = 'Slug non valido o già usato.';
        }
        $canonical = $s('canonical');
        if ($canonical !== '' && !preg_match('#^(https?://|/)#', $canonical)) {
            $errors[] = 'Canonical non valido.';
        }
        return [[
            'title' => $title,
            'slug' => $slug,
            'body' => array_key_exists('body', $in) && $page['template'] === 'page' ? HtmlCleaner::clean((string) $in['body']) : $page['body'],
            'data' => json_encode($in['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'status' => $page['slug'] === 'home' ? 'published' : (in_array($s('status'), ['draft', 'published'], true) ? $s('status') : 'draft'),
            'in_menu' => !empty($in['in_menu']) ? 1 : 0,
            'sort' => (int) ($in['sort'] ?? 0),
            'seo_title' => strip_tags($s('seo_title')) ?: null,
            'seo_description' => mb_substr(strip_tags($s('seo_description')), 0, 320) ?: null,
            'canonical' => $canonical ?: null,
            'noindex' => !empty($in['noindex']) ? 1 : 0,
        ], $errors];
    }

    public static function save(array $page, array $row, int $userId, string $via = ''): void
    {
        $id = (int) $page['id'];
        DB::insert('gf_revisions', ['entity' => 'page', 'entity_id' => $id, 'data' => json_encode($page, JSON_UNESCAPED_UNICODE), 'user_id' => $userId ?: null, 'created_at' => date('Y-m-d H:i:s')]);
        $sets = implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($row)));
        DB::run("UPDATE gf_pages SET $sets, updated_at = NOW() WHERE id = ?", [...array_values($row), $id]);
        if ($row['slug'] !== $page['slug'] && $page['status'] === 'published') {
            DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, 301, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target)', ['/' . $page['slug'] . '/', '/' . $row['slug'] . '/']);
        }
        Cache::contentChanged();
        Audit::log('page.update', "#$id {$row['title']}$via", $userId);
    }
}
