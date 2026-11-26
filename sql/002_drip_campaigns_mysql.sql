-- Цепочки drip-рассылки: dealer_id = 0 — глобальная, иначе override дилера.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS drip_campaigns (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    dealer_id INT UNSIGNED NOT NULL DEFAULT 0,
    steps_json JSON NOT NULL,
    updated_at INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_drip_campaigns_dealer (dealer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;