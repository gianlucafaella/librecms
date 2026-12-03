<?php
// Schema iniziale. Compatibile MySQL 8.0+ e MariaDB 10.6+ (InnoDB, utf8mb4).
// JSON salvato in LONGTEXT (validato in PHP) per compatibilità tra MySQL e MariaDB.
// Indici univoci su VARCHAR(191) per restare entro i limiti di lunghezza delle chiavi.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE IF NOT EXISTS gf_users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(191) NOT NULL,
        display_name VARCHAR(120) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'admin',
        totp_secret_enc TEXT NULL,
        totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
        totp_last_step BIGINT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_users_email (email)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_recovery_codes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        code_hash VARCHAR(255) NOT NULL,
        used_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        KEY ix_rc_user (user_id),
        CONSTRAINT fk_rc_user FOREIGN KEY (user_id) REFERENCES gf_users(id) ON DELETE CASCADE
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_audit_log (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        action VARCHAR(64) NOT NULL,
        detail TEXT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY ix_audit_created (created_at),
        KEY ix_audit_user (user_id)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_settings (
        name VARCHAR(100) NOT NULL PRIMARY KEY,
        value LONGTEXT NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_media (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        path VARCHAR(191) NOT NULL,
        original_url VARCHAR(500) NULL,
        mime VARCHAR(100) NOT NULL DEFAULT '',
        size INT UNSIGNED NOT NULL DEFAULT 0,
        width INT UNSIGNED NULL,
        height INT UNSIGNED NULL,
        alt VARCHAR(255) NOT NULL DEFAULT '',
        title VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_media_path (path)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_pages (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(191) NOT NULL,
        title VARCHAR(255) NOT NULL,
        template VARCHAR(40) NOT NULL DEFAULT 'page',
        intro TEXT NULL,
        body LONGTEXT NULL,
        data LONGTEXT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        in_menu TINYINT(1) NOT NULL DEFAULT 0,
        sort INT NOT NULL DEFAULT 0,
        seo_title VARCHAR(255) NULL,
        seo_description VARCHAR(320) NULL,
        canonical VARCHAR(500) NULL,
        noindex TINYINT(1) NOT NULL DEFAULT 0,
        og_media_id INT UNSIGNED NULL,
        published_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_pages_slug (slug)
    ) $t",

    // Contenuti a lista: articoli del blog, lavori del portfolio, progetti personali.
    "CREATE TABLE IF NOT EXISTS gf_entries (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        type VARCHAR(20) NOT NULL,
        slug VARCHAR(191) NOT NULL,
        title VARCHAR(255) NOT NULL,
        excerpt TEXT NULL,
        body LONGTEXT NULL,
        data LONGTEXT NULL,
        cover_media_id INT UNSIGNED NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'draft',
        featured TINYINT(1) NOT NULL DEFAULT 0,
        sort INT NOT NULL DEFAULT 0,
        seo_title VARCHAR(255) NULL,
        seo_description VARCHAR(320) NULL,
        canonical VARCHAR(500) NULL,
        noindex TINYINT(1) NOT NULL DEFAULT 0,
        wp_id INT UNSIGNED NULL,
        published_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_entries_type_slug (type, slug),
        KEY ix_entries_list (type, status, published_at),
        CONSTRAINT fk_entries_cover FOREIGN KEY (cover_media_id) REFERENCES gf_media(id) ON DELETE SET NULL
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_terms (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        taxonomy VARCHAR(20) NOT NULL,
        slug VARCHAR(191) NOT NULL,
        name VARCHAR(191) NOT NULL,
        UNIQUE KEY uq_terms (taxonomy, slug)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_entry_terms (
        entry_id INT UNSIGNED NOT NULL,
        term_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (entry_id, term_id),
        CONSTRAINT fk_et_entry FOREIGN KEY (entry_id) REFERENCES gf_entries(id) ON DELETE CASCADE,
        CONSTRAINT fk_et_term FOREIGN KEY (term_id) REFERENCES gf_terms(id) ON DELETE CASCADE
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_revisions (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        entity VARCHAR(20) NOT NULL,
        entity_id INT UNSIGNED NOT NULL,
        data LONGTEXT NOT NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        KEY ix_rev_entity (entity, entity_id)
    ) $t",

    "CREATE TABLE IF NOT EXISTS gf_redirects (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        source VARCHAR(191) NOT NULL,
        target VARCHAR(500) NULL,
        code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
        hits INT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_redirect_source (source)
    ) $t",

    // Token per l'API contenuti usata da Claude Code / script locali (solo hash salvato).
    "CREATE TABLE IF NOT EXISTS gf_api_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        name VARCHAR(100) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        scopes VARCHAR(255) NOT NULL DEFAULT 'content:read',
        last_used_at DATETIME NULL,
        expires_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_token_hash (token_hash),
        CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES gf_users(id) ON DELETE CASCADE
    ) $t",
];
