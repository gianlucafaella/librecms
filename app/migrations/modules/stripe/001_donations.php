<?php
// Modulo stripe: donazioni tramite Stripe Checkout. Nessun dato di carta; nome solo con consenso del donatore.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_donations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        session_id VARCHAR(255) NULL,
        payment_intent VARCHAR(255) NULL,
        subscription_id VARCHAR(255) NULL,
        invoice_id VARCHAR(255) NULL,
        amount INT UNSIGNED NOT NULL,
        currency CHAR(3) NOT NULL,
        recurring TINYINT(1) NOT NULL DEFAULT 0,
        livemode TINYINT(1) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        public_name VARCHAR(120) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_donations_session (session_id),
        UNIQUE KEY uq_donations_invoice (invoice_id),
        KEY idx_donations_pi (payment_intent),
        KEY idx_donations_status (status, created_at)
    ) $t",

    // Idempotenza del webhook: ogni evento Stripe è applicato una sola volta.
    "CREATE TABLE IF NOT EXISTS gf_stripe_events (
        event_id VARCHAR(255) NOT NULL PRIMARY KEY,
        type VARCHAR(100) NOT NULL,
        received_at DATETIME NOT NULL
    ) $t",
];
