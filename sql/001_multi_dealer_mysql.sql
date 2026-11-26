-- Мульти-дилер (MySQL 8+ / MariaDB 10.2+). UTF-8MB4 обязателен.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS dealers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(64) NOT NULL,
    name VARCHAR(255) NOT NULL DEFAULT '',
    city_name VARCHAR(128) NOT NULL DEFAULT '',
    phone VARCHAR(32) NOT NULL DEFAULT '',
    email VARCHAR(255) NOT NULL DEFAULT '',
    contact_person VARCHAR(255) NOT NULL DEFAULT '',
    address TEXT NULL,
    website VARCHAR(512) NOT NULL DEFAULT '',
    social_group_url VARCHAR(512) NOT NULL DEFAULT '',
    max_profile_url VARCHAR(512) NOT NULL DEFAULT '',
    max_group_chat_id BIGINT NOT NULL DEFAULT 0,
    bitrix_webhook_url TEXT NULL,
    amo_crm_webhook_url TEXT NULL,
    bitrix_lead_title VARCHAR(255) NULL,
    bitrix_source_id VARCHAR(64) NULL,
    bitrix_source_description VARCHAR(255) NULL,
    settings_json JSON NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dealers_slug (slug),
    KEY idx_dealers_active_sort (is_active, sort_order, city_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS outlets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    dealer_id INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL DEFAULT '',
    address_text TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_outlets_dealer (dealer_id),
    CONSTRAINT fk_outlets_dealer FOREIGN KEY (dealer_id) REFERENCES dealers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS deeplink_codes (
    code VARCHAR(64) NOT NULL,
    dealer_id INT UNSIGNED NOT NULL,
    outlet_id INT UNSIGNED NULL,
    PRIMARY KEY (code),
    KEY idx_deeplink_dealer (dealer_id),
    CONSTRAINT fk_deeplink_dealer FOREIGN KEY (dealer_id) REFERENCES dealers (id) ON DELETE CASCADE,
    CONSTRAINT fk_deeplink_outlet FOREIGN KEY (outlet_id) REFERENCES outlets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bot_users (
    max_user_id BIGINT NOT NULL,
    dealer_id INT UNSIGNED NULL,
    outlet_id INT UNSIGNED NULL,
    deeplink_code VARCHAR(64) NULL,
    started_at INT UNSIGNED NULL,
    contact_at INT UNSIGNED NULL,
    contact_name VARCHAR(255) NULL,
    contact_phone VARCHAR(64) NULL,
    drip_sent_json JSON NULL,
    drip_dialog_blocked TINYINT(1) NOT NULL DEFAULT 0,
    drip_dialog_blocked_at INT UNSIGNED NULL,
    drip_dialog_blocked_reason VARCHAR(64) NULL,
    PRIMARY KEY (max_user_id),
    KEY idx_bot_users_dealer (dealer_id),
    KEY idx_bot_users_contact (contact_at),
    CONSTRAINT fk_bot_users_dealer FOREIGN KEY (dealer_id) REFERENCES dealers (id) ON DELETE SET NULL,
    CONSTRAINT fk_bot_users_outlet FOREIGN KEY (outlet_id) REFERENCES outlets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;