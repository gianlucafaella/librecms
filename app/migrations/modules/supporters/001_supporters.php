<?php
// Modulo supporters: schede sostenitore (pubblicità responsabile), con categoria, logo, visibilità, ordine e contenuti collegati.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_supporters (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(191) NOT NULL,
        name VARCHAR(190) NOT NULL,
        category VARCHAR(100) NULL,
        description TEXT NULL,
        logo_media_id INT UNSIGNED NULL,
        website VARCHAR(500) NULL,
        visible TINYINT(1) NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_supporters_slug (slug),
        CONSTRAINT fk_supporters_logo FOREIGN KEY (logo_media_id) REFERENCES gf_media(id) ON DELETE SET NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_supporter_entries (
        supporter_id INT UNSIGNED NOT NULL,
        entry_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (supporter_id, entry_id),
        KEY idx_supporter_entries_entry (entry_id),
        CONSTRAINT fk_se_supporter FOREIGN KEY (supporter_id) REFERENCES gf_supporters(id) ON DELETE CASCADE,
        CONSTRAINT fk_se_entry FOREIGN KEY (entry_id) REFERENCES gf_entries(id) ON DELETE CASCADE
    ) $t",
];
