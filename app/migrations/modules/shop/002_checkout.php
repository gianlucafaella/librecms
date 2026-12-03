<?php
// Modulo shop: carrello e checkout. Coupon, zone e tariffe di spedizione, aliquote IVA per paese e classe, ordini.
// Importi in centesimi; aliquote in centesimi di punto percentuale (2200 = 22%). Paese '*' = tutti gli altri.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_coupons (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(50) NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'percent',
        amount INT UNSIGNED NOT NULL DEFAULT 0,
        min_total INT UNSIGNED NULL,
        starts_at DATETIME NULL,
        expires_at DATETIME NULL,
        usage_limit INT UNSIGNED NULL,
        per_email_limit INT UNSIGNED NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_coupons_code (code)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_shipping_zones (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        countries VARCHAR(1000) NOT NULL,
        sort INT NOT NULL DEFAULT 0
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_shipping_rates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        zone_id INT UNSIGNED NOT NULL,
        type VARCHAR(20) NOT NULL DEFAULT 'flat',
        name VARCHAR(100) NOT NULL,
        cost INT UNSIGNED NOT NULL DEFAULT 0,
        min_total INT UNSIGNED NULL,
        sort INT NOT NULL DEFAULT 0,
        CONSTRAINT fk_rates_zone FOREIGN KEY (zone_id) REFERENCES gf_shipping_zones(id) ON DELETE CASCADE
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_tax_rates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        country VARCHAR(2) NOT NULL,
        class VARCHAR(20) NOT NULL,
        rate INT UNSIGNED NOT NULL,
        UNIQUE KEY uq_tax_rates (country, class)
    ) $t",

    "INSERT IGNORE INTO gf_tax_rates (country, class, rate) VALUES ('*', 'standard', 2200), ('*', 'reduced', 1000), ('*', 'super', 400), ('*', 'zero', 0)",

    "INSERT INTO gf_shipping_zones (id, name, countries, sort) SELECT 1, 'Italia', 'IT,SM,VA', 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM gf_shipping_zones)",
    "INSERT INTO gf_shipping_zones (id, name, countries, sort) SELECT 2, 'Resto del mondo', '*', 1 FROM DUAL WHERE (SELECT COUNT(*) FROM gf_shipping_zones) = 1",
    "INSERT INTO gf_shipping_rates (zone_id, type, name, cost, min_total, sort) SELECT 1, 'flat', 'Spedizione standard', 690, NULL, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM gf_shipping_rates)",
    "INSERT INTO gf_shipping_rates (zone_id, type, name, cost, min_total, sort) SELECT 1, 'free', 'Spedizione gratuita', 0, 5000, 1 FROM DUAL WHERE (SELECT COUNT(*) FROM gf_shipping_rates) = 1",
    "INSERT INTO gf_shipping_rates (zone_id, type, name, cost, min_total, sort) SELECT 2, 'flat', 'Spedizione internazionale', 1500, NULL, 0 FROM DUAL WHERE (SELECT COUNT(*) FROM gf_shipping_rates) = 2",

    "CREATE TABLE IF NOT EXISTS gf_orders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        number VARCHAR(20) NULL,
        token CHAR(64) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        customer_id INT UNSIGNED NULL,
        email VARCHAR(190) NOT NULL,
        phone VARCHAR(40) NULL,
        billing TEXT NOT NULL,
        shipping TEXT NULL,
        notes TEXT NULL,
        currency CHAR(3) NOT NULL DEFAULT 'EUR',
        prices_include_tax TINYINT(1) NOT NULL DEFAULT 1,
        subtotal INT NOT NULL DEFAULT 0,
        discount INT NOT NULL DEFAULT 0,
        shipping_total INT NOT NULL DEFAULT 0,
        tax_total INT NOT NULL DEFAULT 0,
        total INT NOT NULL DEFAULT 0,
        coupon_code VARCHAR(50) NULL,
        shipping_method VARCHAR(100) NULL,
        payment_method VARCHAR(20) NULL,
        payment_ref VARCHAR(190) NULL,
        paid_at DATETIME NULL,
        stock_reduced TINYINT(1) NOT NULL DEFAULT 0,
        tracking_carrier VARCHAR(100) NULL,
        tracking_number VARCHAR(100) NULL,
        tracking_url VARCHAR(500) NULL,
        shipped_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_orders_token (token),
        UNIQUE KEY uq_orders_number (number),
        KEY idx_orders_status (status, created_at),
        KEY idx_orders_email (email),
        KEY idx_orders_coupon (coupon_code)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_order_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        order_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED NULL,
        variant_id INT UNSIGNED NULL,
        name VARCHAR(190) NOT NULL,
        variant_label VARCHAR(255) NULL,
        sku VARCHAR(64) NULL,
        qty INT UNSIGNED NOT NULL,
        unit_price INT NOT NULL,
        total INT NOT NULL,
        tax INT NOT NULL DEFAULT 0,
        tax_rate INT UNSIGNED NOT NULL DEFAULT 0,
        digital TINYINT(1) NOT NULL DEFAULT 0,
        KEY idx_order_items_order (order_id),
        CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES gf_orders(id) ON DELETE CASCADE,
        CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES gf_products(id) ON DELETE SET NULL,
        CONSTRAINT fk_items_variant FOREIGN KEY (variant_id) REFERENCES gf_product_variants(id) ON DELETE SET NULL
    ) $t",
];
