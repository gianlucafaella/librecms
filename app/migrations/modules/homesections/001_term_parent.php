<?php
// Modulo homesections: categorie del blog con una categoria madre (un solo livello di sottocategorie).
// Ripetibile: la colonna e il vincolo si aggiungono solo se mancano (MySQL 8 non ha ADD COLUMN IF NOT EXISTS).
return [
    function (PDO $pdo): void {
        $has = fn (string $sql) => (bool) $pdo->query($sql)->fetchColumn();
        if (!$has("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gf_terms' AND COLUMN_NAME = 'parent_id'")) {
            $pdo->exec('ALTER TABLE gf_terms ADD COLUMN parent_id INT UNSIGNED NULL AFTER name, ADD KEY idx_terms_parent (parent_id)');
        }
        if (!$has("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gf_terms' AND CONSTRAINT_NAME = 'fk_terms_parent'")) {
            $pdo->exec('ALTER TABLE gf_terms ADD CONSTRAINT fk_terms_parent FOREIGN KEY (parent_id) REFERENCES gf_terms(id) ON DELETE SET NULL');
        }
    },
];
