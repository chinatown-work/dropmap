-- Dropmap schema. No sample customer data.
-- mysql -u USER -p DATABASE < sql/schema.sql

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `admin_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `action` varchar(60) NOT NULL,
  `target_type` varchar(30) NOT NULL,
  `target_id` varchar(64) NOT NULL,
  `old_value` text,
  `new_value` text,
  `note` varchar(500) DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_target` (`target_type`,`target_id`),
  KEY `ix_date` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `driver_drops` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code_id` varchar(24) NOT NULL,
  `driver_token` varchar(16) NOT NULL,
  `drop_date` date NOT NULL,
  `drop_time` time DEFAULT NULL,
  `postcode` varchar(12) DEFAULT NULL,
  `postcode_sec` varchar(10) DEFAULT NULL,
  `lat` decimal(9,6) DEFAULT NULL,
  `lng` decimal(9,6) DEFAULT NULL,
  `flyer_count` int NOT NULL DEFAULT '0',
  `source` enum('gps','manual') NOT NULL DEFAULT 'gps',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_code` (`code_id`),
  KEY `ix_date` (`drop_date`),
  KEY `ix_token` (`driver_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `magic_links` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `token` varchar(80) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token` (`token`),
  KEY `ix_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pending_carts` (
  `cart_id` varchar(36) NOT NULL,
  `cart_json` text NOT NULL,
  `created_at` datetime NOT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`cart_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `qrcodes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code_id` varchar(24) NOT NULL,
  `email` varchar(255) NOT NULL,
  `shop` varchar(255) NOT NULL,
  `postcode` varchar(12) NOT NULL,
  `radius` tinyint NOT NULL DEFAULT '3',
  `target_url` varchar(512) NOT NULL,
  `generated_date` date NOT NULL,
  `driver_token` varchar(16) NOT NULL,
  `stripe_session` varchar(120) DEFAULT NULL,
  `activated_at` datetime DEFAULT NULL,
  `status` enum('active','refunded','disabled') NOT NULL DEFAULT 'active',
  `is_test` tinyint(1) NOT NULL DEFAULT '0',
  `admin_note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_code` (`code_id`),
  UNIQUE KEY `uq_driver` (`driver_token`),
  KEY `ix_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `scans` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code_id` varchar(24) NOT NULL,
  `scan_date` date NOT NULL,
  `postcode` varchar(12) DEFAULT NULL,
  `postcode_sec` varchar(10) DEFAULT NULL,
  `device_hash` varchar(64) NOT NULL,
  `user_agent` varchar(512) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dedup` (`code_id`,`scan_date`,`device_hash`),
  KEY `ix_code` (`code_id`),
  KEY `ix_date` (`scan_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id` tinyint NOT NULL DEFAULT '1',
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`id`, `updated_at`) VALUES (1, NOW());

SET FOREIGN_KEY_CHECKS = 1;
