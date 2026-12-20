<?php

/*
 * Initial schema.
 *
 * "lists" and "items" are shared by templates and inventories: a list belongs
 * either to a template (template_id) or to an inventory (inventory_id).
 * All timestamps are stored in UTC as "Y-m-d H:i:s".
 */

return [
    'sqlite' => [
        'CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email VARCHAR(190) NOT NULL UNIQUE,
            name VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            must_change_password INTEGER NOT NULL DEFAULT 0,
            session_version INTEGER NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )',
        'CREATE TABLE user_permissions (
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            permission VARCHAR(50) NOT NULL,
            PRIMARY KEY (user_id, permission)
        )',
        'CREATE TABLE password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL
        )',
        'CREATE TABLE login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            scope VARCHAR(20) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL
        )',
        'CREATE INDEX idx_login_attempts_lookup ON login_attempts (scope, key_hash, created_at)',
        'CREATE TABLE settings (
            name VARCHAR(100) NOT NULL PRIMARY KEY,
            value TEXT NOT NULL
        )',
        'CREATE TABLE templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(190) NOT NULL,
            description VARCHAR(1000) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )',
        'CREATE TABLE inventories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name VARCHAR(190) NOT NULL,
            inventory_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            template_id INTEGER NULL REFERENCES templates(id) ON DELETE SET NULL,
            created_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            completed_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            completed_at DATETIME NULL
        )',
        'CREATE INDEX idx_inventories_status ON inventories (status, inventory_date)',
        'CREATE TABLE lists (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            template_id INTEGER NULL REFERENCES templates(id) ON DELETE CASCADE,
            inventory_id INTEGER NULL REFERENCES inventories(id) ON DELETE CASCADE,
            name VARCHAR(190) NOT NULL,
            location VARCHAR(190) NOT NULL DEFAULT \'\',
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )',
        'CREATE INDEX idx_lists_template ON lists (template_id, sort_order)',
        'CREATE INDEX idx_lists_inventory ON lists (inventory_id, sort_order)',
        'CREATE TABLE items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            list_id INTEGER NOT NULL REFERENCES lists(id) ON DELETE CASCADE,
            item_key CHAR(32) NOT NULL,
            name VARCHAR(255) NOT NULL,
            article_no VARCHAR(100) NOT NULL DEFAULT \'\',
            unit VARCHAR(50) NOT NULL DEFAULT \'\',
            price DECIMAL(15,4) NULL,
            note VARCHAR(500) NOT NULL DEFAULT \'\',
            sort_order INTEGER NOT NULL DEFAULT 0,
            quantity DECIMAL(15,3) NULL,
            counted_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            counted_at DATETIME NULL,
            reserved_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            reserved_until DATETIME NULL,
            added_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )',
        'CREATE INDEX idx_items_list ON items (list_id, sort_order)',
        'CREATE INDEX idx_items_key ON items (item_key)',
        'CREATE INDEX idx_items_reserved ON items (reserved_by)',
        'CREATE INDEX idx_items_counted ON items (counted_by, counted_at)',
        'CREATE TABLE audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
            user_name VARCHAR(190) NOT NULL DEFAULT \'\',
            action VARCHAR(100) NOT NULL,
            details TEXT NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL
        )',
        'CREATE INDEX idx_audit_log_created ON audit_log (created_at)',
    ],

    'mysql' => [
        'CREATE TABLE users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            name VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            session_version INT UNSIGNED NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_users_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE user_permissions (
            user_id INT UNSIGNED NOT NULL,
            permission VARCHAR(50) NOT NULL,
            PRIMARY KEY (user_id, permission),
            CONSTRAINT fk_user_permissions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE password_resets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_password_resets_token (token_hash),
            CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE login_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            scope VARCHAR(20) NOT NULL,
            key_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_login_attempts_lookup (scope, key_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE settings (
            name VARCHAR(100) NOT NULL PRIMARY KEY,
            value TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE templates (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(190) NOT NULL,
            description VARCHAR(1000) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE inventories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(190) NOT NULL,
            inventory_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL,
            template_id INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            completed_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            KEY idx_inventories_status (status, inventory_date),
            CONSTRAINT fk_inventories_template FOREIGN KEY (template_id) REFERENCES templates (id) ON DELETE SET NULL,
            CONSTRAINT fk_inventories_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
            CONSTRAINT fk_inventories_completed_by FOREIGN KEY (completed_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE lists (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            template_id INT UNSIGNED NULL,
            inventory_id INT UNSIGNED NULL,
            name VARCHAR(190) NOT NULL,
            location VARCHAR(190) NOT NULL DEFAULT \'\',
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_lists_template (template_id, sort_order),
            KEY idx_lists_inventory (inventory_id, sort_order),
            CONSTRAINT fk_lists_template FOREIGN KEY (template_id) REFERENCES templates (id) ON DELETE CASCADE,
            CONSTRAINT fk_lists_inventory FOREIGN KEY (inventory_id) REFERENCES inventories (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            list_id INT UNSIGNED NOT NULL,
            item_key CHAR(32) NOT NULL,
            name VARCHAR(255) NOT NULL,
            article_no VARCHAR(100) NOT NULL DEFAULT \'\',
            unit VARCHAR(50) NOT NULL DEFAULT \'\',
            price DECIMAL(15,4) NULL,
            note VARCHAR(500) NOT NULL DEFAULT \'\',
            sort_order INT NOT NULL DEFAULT 0,
            quantity DECIMAL(15,3) NULL,
            counted_by INT UNSIGNED NULL,
            counted_at DATETIME NULL,
            reserved_by INT UNSIGNED NULL,
            reserved_until DATETIME NULL,
            added_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_items_list (list_id, sort_order),
            KEY idx_items_key (item_key),
            KEY idx_items_reserved (reserved_by),
            KEY idx_items_counted (counted_by, counted_at),
            CONSTRAINT fk_items_list FOREIGN KEY (list_id) REFERENCES lists (id) ON DELETE CASCADE,
            CONSTRAINT fk_items_counted_by FOREIGN KEY (counted_by) REFERENCES users (id) ON DELETE SET NULL,
            CONSTRAINT fk_items_reserved_by FOREIGN KEY (reserved_by) REFERENCES users (id) ON DELETE SET NULL,
            CONSTRAINT fk_items_added_by FOREIGN KEY (added_by) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE audit_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            user_name VARCHAR(190) NOT NULL DEFAULT \'\',
            action VARCHAR(100) NOT NULL,
            details TEXT NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL,
            KEY idx_audit_log_created (created_at),
            CONSTRAINT fk_audit_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ],
];
