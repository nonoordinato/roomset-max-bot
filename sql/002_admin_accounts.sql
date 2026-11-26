CREATE TABLE IF NOT EXISTS admin_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    login VARCHAR(64) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('owner', 'dealer') NOT NULL DEFAULT 'owner',
    dealer_id INT UNSIGNED NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    last_login_at INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_admin_login (login),
    KEY idx_admin_dealer (dealer_id),
    CONSTRAINT fk_admin_dealer FOREIGN KEY (dealer_id) REFERENCES dealers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;