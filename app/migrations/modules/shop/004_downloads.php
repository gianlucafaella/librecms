<?php
// Modulo shop: link di download dei prodotti digitali (token casuale, scadenza e numero massimo di download).
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
return [
    "CREATE TABLE IF NOT EXISTS gf_order_downloads (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED NULL,
        name VARCHAR(190) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        token CHAR(64) NOT NULL,
        downloads INT UNSIGNED NOT NULL DEFAULT 0,
        max_downloads INT UNSIGNED NULL,
        expires_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_downloads_token (token),
        KEY idx_downloads_order (order_id),
        CONSTRAINT fk_downloads_order FOREIGN KEY (order_id) REFERENCES gf_orders(id) ON DELETE CASCADE
    ) $t",
];
