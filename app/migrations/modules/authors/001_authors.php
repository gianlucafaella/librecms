<?php
// Modulo authors: profili autore (anche senza account nel CMS) e autori multipli per contenuto, in ordine.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_authors (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(191) NOT NULL,
        name VARCHAR(190) NOT NULL,
        bio TEXT NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_authors_slug (slug),
        UNIQUE KEY uq_authors_user (user_id),
        CONSTRAINT fk_authors_user FOREIGN KEY (user_id) REFERENCES gf_users(id) ON DELETE SET NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_entry_authors (
        entry_id INT UNSIGNED NOT NULL,
        author_id INT UNSIGNED NOT NULL,
        position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (entry_id, author_id),
        KEY ix_entry_authors_author (author_id),
        CONSTRAINT fk_ea_entry FOREIGN KEY (entry_id) REFERENCES gf_entries(id) ON DELETE CASCADE,
        CONSTRAINT fk_ea_author FOREIGN KEY (author_id) REFERENCES gf_authors(id) ON DELETE CASCADE
    ) $t",
];
