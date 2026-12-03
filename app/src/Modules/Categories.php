<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Controllers\Admin\Base;
use GF\Core\Database as DB;

/**
 * Categorie del blog (modulo homesections): gf_terms con taxonomy 'category' e una categoria madre facoltativa.
 * Un solo livello di sottocategorie, come le tendine del menu.
 */
final class Categories
{
    /** Tutte le categorie in ordine ad albero (madre, poi le sue figlie), con depth 0/1 e numero di articoli. */
    public static function all(): array
    {
        $rows = DB::all("SELECT t.id, t.slug, t.name, t.parent_id, COUNT(et.entry_id) AS n FROM gf_terms t
            LEFT JOIN gf_entry_terms et ON et.term_id = t.id WHERE t.taxonomy = 'category' GROUP BY t.id, t.slug, t.name, t.parent_id ORDER BY t.name");
        $ids = array_column($rows, 'id');
        $out = [];
        foreach ($rows as $r) {
            // Le orfane (madre inesistente) si trattano come principali.
            if ($r['parent_id'] === null || !in_array($r['parent_id'], $ids)) {
                $out[] = $r + ['depth' => 0];
                foreach ($rows as $c) {
                    if ((int) $c['parent_id'] === (int) $r['id']) {
                        $out[] = $c + ['depth' => 1];
                    }
                }
            }
        }
        return $out;
    }

    public static function find(int $id): ?array
    {
        return DB::one("SELECT * FROM gf_terms WHERE id = ? AND taxonomy = 'category'", [$id]);
    }

    /** Crea o modifica. @return array{0: ?int, 1: list<string>} id ed errori */
    public static function save(?int $id, string $name, string $slug, ?int $parentId): array
    {
        $name = trim(strip_tags($name));
        $slug = Base::slugify($slug !== '' ? $slug : $name);
        $errors = [];
        if ($name === '') {
            $errors[] = 'Il nome è obbligatorio.';
        }
        if ($slug === '') {
            $errors[] = 'L’indirizzo non è valido.';
        } elseif (in_array($slug, ['blog', 'portfolio', 'progetti'], true)) {
            $errors[] = 'L’indirizzo «' . $slug . '» è riservato.';
        } elseif (DB::value("SELECT id FROM gf_terms WHERE taxonomy = 'category' AND slug = ? AND id <> ?", [$slug, (int) $id])) {
            $errors[] = 'Esiste già una categoria con l’indirizzo «' . $slug . '».';
        }
        if ($parentId) {
            $parent = self::find($parentId);
            if (!$parent || $parentId === $id) {
                $errors[] = 'Categoria madre non valida.';
            } elseif ($parent['parent_id'] !== null) {
                $errors[] = 'La categoria madre deve essere una categoria principale (un solo livello di sottocategorie).';
            } elseif ($id && DB::value("SELECT COUNT(*) FROM gf_terms WHERE parent_id = ?", [$id])) {
                $errors[] = 'Questa categoria ha delle sottocategorie: non può diventare a sua volta una sottocategoria.';
            }
        }
        if ($errors) {
            return [null, $errors];
        }
        $name = mb_substr($name, 0, 190);
        if ($id) {
            DB::run('UPDATE gf_terms SET name = ?, slug = ?, parent_id = ? WHERE id = ?', [$name, $slug, $parentId ?: null, $id]);
            return [$id, []];
        }
        DB::run("INSERT INTO gf_terms (taxonomy, slug, name, parent_id) VALUES ('category', ?, ?, ?)", [$slug, $name, $parentId ?: null]);
        return [(int) DB::pdo()->lastInsertId(), []];
    }

    /** Elimina la categoria: gli articoli restano (perdono solo il collegamento), le sottocategorie diventano principali. */
    public static function delete(int $id): void
    {
        DB::run('UPDATE gf_terms SET parent_id = NULL WHERE parent_id = ?', [$id]);
        DB::run("DELETE FROM gf_terms WHERE id = ? AND taxonomy = 'category'", [$id]);
    }

    /** @return list<int> */
    public static function forEntry(int $entryId): array
    {
        return array_map('intval', array_column(DB::all("SELECT t.id FROM gf_terms t JOIN gf_entry_terms et ON et.term_id = t.id
            WHERE et.entry_id = ? AND t.taxonomy = 'category'", [$entryId]), 'id'));
    }

    public static function saveForEntry(int $entryId, array $ids): void
    {
        DB::run("DELETE et FROM gf_entry_terms et JOIN gf_terms t ON t.id = et.term_id WHERE et.entry_id = ? AND t.taxonomy = 'category'", [$entryId]);
        foreach (array_unique(array_map('intval', $ids)) as $tid) {
            DB::run("INSERT IGNORE INTO gf_entry_terms (entry_id, term_id) SELECT ?, id FROM gf_terms WHERE id = ? AND taxonomy = 'category'", [$entryId, $tid]);
        }
    }

    /** La categoria e le sue sottocategorie (l'archivio della madre mostra anche gli articoli delle figlie). @return list<int> */
    public static function withChildren(int $id): array
    {
        return array_merge([$id], array_map('intval', array_column(DB::all('SELECT id FROM gf_terms WHERE parent_id = ?', [$id]), 'id')));
    }

    /** Voci per una tendina automatica del menu: tutte le categorie, le sottocategorie con depth 1. */
    public static function menuChildren(): array
    {
        return array_map(fn ($c) => ['label' => $c['name'], 'url' => '/category/' . $c['slug'] . '/', 'depth' => $c['depth']], self::all());
    }
}
