<?php
declare(strict_types=1);

namespace GF\Core;

use PDO;

/**
 * Migrazioni versionate (app/migrations/NNN_nome.php → array di SQL o callable(PDO)).
 * Il DDL MySQL non è transazionale: ogni passo deve essere idempotente
 * (CREATE TABLE IF NOT EXISTS, controlli prima degli ALTER), così una migrazione
 * interrotta può essere rieseguita in sicurezza. La versione viene registrata solo a fine migrazione.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir = APP_PATH . '/migrations')
    {
    }

    public function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS gf_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function available(): array
    {
        $files = glob($this->dir . '/[0-9][0-9][0-9]_*.php') ?: [];
        if (SITE_OVERLAY && $this->dir === APP_PATH . '/migrations') {
            // Sviluppo: le migrazioni del sito sostituiscono (stesso nome) o si aggiungono a quelle del core.
            $files = array_merge($files, glob(SITE_OVERLAY . '/app/migrations/[0-9][0-9][0-9]_*.php') ?: []);
        }
        $list = array_combine(array_map(fn ($f) => basename($f, '.php'), $files), $files);
        // Migrazioni dei moduli attivi per il sito: versione "<modulo>/NNN_nome", applicate dopo quelle del core.
        foreach ($this->dir === APP_PATH . '/migrations' ? Edition::modules() : [] as $mod) {
            foreach (glob($this->dir . '/modules/' . $mod . '/[0-9][0-9][0-9]_*.php') ?: [] as $f) {
                $list[$mod . '/' . basename($f, '.php')] = $f;
            }
        }
        ksort($list, SORT_STRING);
        return $list;
    }

    public function applied(): array
    {
        $this->ensureTable();
        return $this->pdo->query('SELECT version FROM gf_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function pending(): array
    {
        return array_diff_key($this->available(), array_flip($this->applied()));
    }

    /**
     * Applica le migrazioni in sospeso. Se una migrazione attiva dei moduli (LibreCMS), le loro migrazioni
     * vengono applicate nello stesso giro.
     * @return string[] versioni applicate in questa esecuzione
     */
    public function migrate(): array
    {
        $done = [];
        while ($pending = $this->pending()) {
            $done = array_merge($done, $this->migrateList($pending));
            \GF\Repositories\Settings::forget();
            Edition::reset();
        }
        return $done;
    }

    private function migrateList(array $pending): array
    {
        $done = [];
        foreach ($pending as $version => $file) {
            $steps = require $file;
            foreach ($steps as $i => $step) {
                try {
                    is_callable($step) ? $step($this->pdo) : $this->pdo->exec($step);
                } catch (\Throwable $e) {
                    throw new \RuntimeException("Migrazione $version, passo $i: " . $e->getMessage(), 0, $e);
                }
            }
            $st = $this->pdo->prepare('INSERT INTO gf_migrations (version, applied_at) VALUES (?, NOW())');
            $st->execute([$version]);
            $done[] = $version;
        }
        return $done;
    }
}
