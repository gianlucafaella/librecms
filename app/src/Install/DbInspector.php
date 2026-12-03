<?php
declare(strict_types=1);

namespace GF\Install;

use PDO;

/** Riconosce MySQL/MariaDB e verifica le caratteristiche richieste prima di eseguire le migrazioni. */
final class DbInspector
{
    public const MIN_MYSQL = '8.0.0';
    public const MIN_MARIADB = '10.6.0';

    public static function inspect(PDO $pdo): array
    {
        $raw = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $isMaria = stripos($raw, 'mariadb') !== false;
        preg_match('/^(\d+\.\d+\.\d+)/', $raw, $m);
        $version = $m[1] ?? '0.0.0';
        $min = $isMaria ? self::MIN_MARIADB : self::MIN_MYSQL;

        $checks = [];
        $checks[] = ['Server', ($isMaria ? 'MariaDB ' : 'MySQL ') . $version, version_compare($version, $min, '>=') ? 'ok' : 'fail', 'Minimo ' . $min];

        $engines = $pdo->query('SHOW ENGINES')->fetchAll(PDO::FETCH_ASSOC);
        $innodb = array_filter($engines, fn ($e) => strcasecmp($e['Engine'], 'InnoDB') === 0 && in_array(strtoupper($e['Support']), ['YES', 'DEFAULT'], true));
        $checks[] = ['Motore', 'InnoDB (transazioni e foreign key)', $innodb ? 'ok' : 'fail', ''];

        $cs = $pdo->query("SHOW CHARACTER SET LIKE 'utf8mb4'")->fetch();
        $checks[] = ['Charset', 'utf8mb4', $cs ? 'ok' : 'fail', ''];

        // Privilegi reali: crea, altera e rimuove due tabelle di prova con foreign key.
        $priv = 'ok';
        $detail = 'CREATE, ALTER, INDEX, REFERENCES, DROP';
        try {
            $pdo->exec('DROP TABLE IF EXISTS gf__probe_child, gf__probe');
            $pdo->exec('CREATE TABLE gf__probe (id INT PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->exec('CREATE TABLE gf__probe_child (id INT PRIMARY KEY, pid INT, CONSTRAINT fk_gf_probe FOREIGN KEY (pid) REFERENCES gf__probe(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $pdo->exec('ALTER TABLE gf__probe ADD COLUMN v VARCHAR(10) NULL, ADD INDEX ix_v (v)');
            $pdo->beginTransaction();
            $pdo->exec('INSERT INTO gf__probe (id) VALUES (1)');
            $pdo->rollBack();
            $n = (int) $pdo->query('SELECT COUNT(*) FROM gf__probe')->fetchColumn();
            if ($n !== 0) {
                $priv = 'fail';
                $detail = 'Le transazioni non funzionano';
            }
        } catch (\Throwable $e) {
            $priv = 'fail';
            $detail = 'Privilegi insufficienti: ' . $e->getMessage();
        } finally {
            try {
                $pdo->exec('DROP TABLE IF EXISTS gf__probe_child, gf__probe');
            } catch (\Throwable) {
            }
        }
        $checks[] = ['Privilegi', 'Creazione tabelle, foreign key, transazioni', $priv, $detail];

        return [
            'server' => $isMaria ? 'MariaDB' : 'MySQL',
            'version' => $version,
            'checks' => $checks,
            'ok' => !array_filter($checks, fn ($c) => $c[2] === 'fail'),
        ];
    }
}
