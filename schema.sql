-- Кодировка: utf8mb4
-- Система управления турникетом

CREATE DATABASE IF NOT EXISTS turnstile_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE turnstile_db;

-- Таблица платежей
CREATE TABLE IF NOT EXISTS `payments` (
  `id`                   INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `status`               ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  `amount`               DECIMAL(10,2)    NOT NULL,
  `kaspi_transaction_id` VARCHAR(255)     DEFAULT NULL,
  `created_at`           DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kaspi_txn` (`kaspi_transaction_id`),
  INDEX `idx_status`      (`status`),
  INDEX `idx_created_at`  (`created_at`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Таблица настроек
CREATE TABLE IF NOT EXISTS `settings` (
  `key`   VARCHAR(100) NOT NULL,
  `value` TEXT         NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Начальные значения настроек
INSERT INTO `settings` (`key`, `value`) VALUES
  ('entry_price',        '500'),
  ('controller_ip',      '192.168.1.201'),
  ('controller_port',    '4370')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
