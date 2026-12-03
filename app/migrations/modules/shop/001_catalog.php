<?php
// Modulo shop: catalogo prodotti (semplici, con varianti, digitali), categorie e indice degli attributi per i filtri.
// Prezzi in centesimi. price_min/price_max/in_stock sono ricalcolati a ogni salvataggio (Shop::refresh).
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_product_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        parent_id INT UNSIGNED NULL,
        slug VARCHAR(191) NOT NULL,
        name VARCHAR(190) NOT NULL,
        description TEXT NULL,
        sort INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_product_categories_slug (slug),
        CONSTRAINT fk_product_categories_parent FOREIGN KEY (parent_id) REFERENCES gf_product_categories(id) ON DELETE SET NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(191) NOT NULL,
        name VARCHAR(190) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        excerpt TEXT NULL,
        body MEDIUMTEXT NULL,
        price INT UNSIGNED NOT NULL DEFAULT 0,
        sale_price INT UNSIGNED NULL,
        sku VARCHAR(64) NULL,
        manage_stock TINYINT(1) NOT NULL DEFAULT 0,
        stock INT NOT NULL DEFAULT 0,
        low_stock INT NOT NULL DEFAULT 2,
        backorders TINYINT(1) NOT NULL DEFAULT 0,
        tax_class VARCHAR(20) NOT NULL DEFAULT 'standard',
        weight INT UNSIGNED NOT NULL DEFAULT 0,
        image_media_id INT UNSIGNED NULL,
        gallery TEXT NULL,
        attributes TEXT NULL,
        has_variants TINYINT(1) NOT NULL DEFAULT 0,
        digital TINYINT(1) NOT NULL DEFAULT 0,
        file_path VARCHAR(255) NULL,
        file_name VARCHAR(255) NULL,
        download_limit INT UNSIGNED NOT NULL DEFAULT 5,
        download_days INT UNSIGNED NOT NULL DEFAULT 30,
        featured TINYINT(1) NOT NULL DEFAULT 0,
        sort INT NOT NULL DEFAULT 0,
        price_min INT UNSIGNED NOT NULL DEFAULT 0,
        price_max INT UNSIGNED NOT NULL DEFAULT 0,
        on_sale TINYINT(1) NOT NULL DEFAULT 0,
        in_stock TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_products_slug (slug),
        UNIQUE KEY uq_products_sku (sku),
        KEY idx_products_list (status, featured, sort),
        KEY idx_products_price (price_min, price_max),
        CONSTRAINT fk_products_image FOREIGN KEY (image_media_id) REFERENCES gf_media(id) ON DELETE SET NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_product_variants (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        combo CHAR(40) NOT NULL,
        attrs TEXT NOT NULL,
        label VARCHAR(255) NOT NULL,
        sku VARCHAR(64) NULL,
        price INT UNSIGNED NULL,
        sale_price INT UNSIGNED NULL,
        stock INT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        sort INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_variants_combo (product_id, combo),
        UNIQUE KEY uq_variants_sku (sku),
        CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES gf_products(id) ON DELETE CASCADE
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_product_category_map (
        product_id INT UNSIGNED NOT NULL,
        category_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (product_id, category_id),
        KEY idx_pcm_category (category_id),
        CONSTRAINT fk_pcm_product FOREIGN KEY (product_id) REFERENCES gf_products(id) ON DELETE CASCADE,
        CONSTRAINT fk_pcm_category FOREIGN KEY (category_id) REFERENCES gf_product_categories(id) ON DELETE CASCADE
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_product_attrs (
        product_id INT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        value VARCHAR(100) NOT NULL,
        PRIMARY KEY (product_id, name, value),
        KEY idx_product_attrs_value (name, value),
        CONSTRAINT fk_pattrs_product FOREIGN KEY (product_id) REFERENCES gf_products(id) ON DELETE CASCADE
    ) $t",
];
