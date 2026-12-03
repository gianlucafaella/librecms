<?php
// Modulo collaborations: proposte culturali ed editoriali dal form pubblico. Dati personali solo per gli amministratori.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_collaborations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(190) NOT NULL,
        presentation TEXT NOT NULL,
        project TEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'new',
        admin_notes TEXT NULL,
        consent_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        KEY idx_collab_status (status, created_at)
    ) $t",
];
