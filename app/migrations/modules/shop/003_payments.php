<?php
// Modulo shop, pagamenti: eventi webhook già elaborati (Stripe e PayPal), per non applicarli due volte.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
return [
    "CREATE TABLE IF NOT EXISTS gf_payment_events (
        provider VARCHAR(10) NOT NULL,
        event_id VARCHAR(100) NOT NULL,
        type VARCHAR(100) NOT NULL,
        received_at DATETIME NOT NULL,
        PRIMARY KEY (provider, event_id)
    ) $t",
];
