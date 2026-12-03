<?php
// Aggiornamento a LibreCMS di un sito esistente (Portfolio o Blog/podcast): ricava configurazione e moduli dai dati,
// senza modificare contenuti, account, file o URL. Su un'installazione nuova (nessuna pagina) non fa nulla:
// la configurazione la sceglie l'installer.

return [
    function (PDO $pdo): void {
        $q = fn (string $sql) => $pdo->query($sql)->fetchColumn();
        if ((string) $q("SELECT value FROM gf_settings WHERE name = 'edition'") !== '' || !(int) $q('SELECT COUNT(*) FROM gf_pages')) {
            return;
        }
        $hasType = fn (string $t) => (int) $q("SELECT COUNT(*) FROM gf_entries WHERE type = " . $pdo->quote($t)) > 0
            || (int) $q("SELECT COUNT(*) FROM gf_pages WHERE template = " . $pdo->quote("archive:$t")) > 0;

        $edition = match (true) {
            $hasType('portfolio') || $hasType('project') => 'portfolio',
            $hasType('post') => 'blog',
            $hasType('podcast') || $hasType('song') => 'podcast',
            default => 'blog',
        };

        // Moduli usati finora: quelli con migrazioni applicate e quelli che si riconoscono dai contenuti.
        $modules = [];
        foreach ($pdo->query('SELECT version FROM gf_migrations')->fetchAll(PDO::FETCH_COLUMN) as $v) {
            if (str_contains($v, '/')) {
                $modules[] = strstr($v, '/', true);
            }
        }
        $like = fn (string $needle) => (int) $q('SELECT COUNT(*) FROM gf_entries WHERE body LIKE ' . $pdo->quote("%$needle%"))
            + (int) $q('SELECT COUNT(*) FROM gf_pages WHERE body LIKE ' . $pdo->quote("%$needle%")) > 0;
        if ($hasType('podcast')) {
            $modules[] = 'podcast';
        }
        if ($hasType('song')) {
            $modules[] = 'music';
        }
        if ($like('data-embed')) {
            $modules[] = 'embeds';
        }
        if ($like('data-note')) {
            $modules[] = 'footnotes';
        }
        if ((string) $q("SELECT value FROM gf_settings WHERE name = 'menu'") !== '') {
            $modules[] = 'menu';
        }
        $modules = array_values(array_unique(array_intersect(SITE['editions'][$edition]['modules'], $modules)));

        $st = $pdo->prepare('INSERT INTO gf_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
        $st->execute(['edition', $edition]);
        $st->execute(['modules', json_encode($modules)]);
    },
];
