<?php
// Modulo shop: account dei clienti, separati dagli utenti del pannello (niente ruoli, niente accesso a /admin).
// I token (conferma email, nuova password) sono salvati solo come hash SHA-256.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
return [
    "CREATE TABLE IF NOT EXISTS gf_customers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        name VARCHAR(190) NOT NULL DEFAULT '',
        phone VARCHAR(40) NULL,
        billing TEXT NULL,
        shipping TEXT NULL,
        verified_at DATETIME NULL,
        token_hash CHAR(64) NULL,
        token_type VARCHAR(10) NULL,
        token_expires DATETIME NULL,
        created_at DATETIME NOT NULL,
        last_login_at DATETIME NULL,
        UNIQUE KEY uq_customers_email (email),
        KEY idx_customers_token (token_hash)
    ) $t",
];
