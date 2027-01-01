-- ============================================================================
-- CredX - Migração 003: Cobranças (CRX) e Leitor de E-mails do PagBank
-- Segura para bancos já em uso: apenas cria tabelas novas.
-- ============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `charges` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `charge_code` VARCHAR(20) NULL DEFAULT NULL,
    `installment_id` INT UNSIGNED NOT NULL,
    `expected_amount_cents` BIGINT NOT NULL,
    `payment_link` VARCHAR(500) NULL DEFAULT NULL,
    `status` ENUM('pending', 'paid', 'cancelled') NOT NULL DEFAULT 'pending',
    `payment_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_charges_code` (`charge_code`),
    UNIQUE KEY `uk_charges_payment` (`payment_id`),
    KEY `idx_charges_installment` (`installment_id`, `status`),
    CONSTRAINT `fk_charges_installment` FOREIGN KEY (`installment_id`) REFERENCES `loan_installments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_charges_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_charges_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_notifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `source` VARCHAR(20) NOT NULL,
    `sender_email` VARCHAR(190) NOT NULL DEFAULT '',
    `sender_name` VARCHAR(190) NOT NULL DEFAULT '',
    `subject` VARCHAR(255) NOT NULL DEFAULT '',
    `auth_results` TEXT NULL DEFAULT NULL,
    `received_at` DATETIME NOT NULL,
    `body_encrypted` MEDIUMTEXT NULL DEFAULT NULL,
    `extracted_json` LONGTEXT NOT NULL,
    `crx_code` VARCHAR(20) NULL DEFAULT NULL,
    `external_id` VARCHAR(100) NULL DEFAULT NULL,
    `amount_cents` BIGINT NULL DEFAULT NULL,
    `charge_id` INT UNSIGNED NULL DEFAULT NULL,
    `status` ENUM('awaiting', 'unrecognized', 'ignored', 'duplicate', 'confirmed', 'rejected') NOT NULL,
    `validation_json` LONGTEXT NOT NULL,
    `confirmed_external_id` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Preenchido na confirmação: impede reutilizar a transação',
    `payment_id` INT UNSIGNED NULL DEFAULT NULL,
    `reviewed_by` INT UNSIGNED NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `review_note` VARCHAR(500) NULL DEFAULT NULL,
    `processed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_email_message` (`message_id`),
    UNIQUE KEY `uk_email_confirmed_external` (`confirmed_external_id`),
    UNIQUE KEY `uk_email_payment` (`payment_id`),
    KEY `idx_email_status` (`status`, `received_at`),
    KEY `idx_email_charge` (`charge_id`),
    CONSTRAINT `fk_email_charge` FOREIGN KEY (`charge_id`) REFERENCES `charges` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_email_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_email_user` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `email_processing_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `notification_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `level` ENUM('info', 'warning', 'error') NOT NULL DEFAULT 'info',
    `event` VARCHAR(60) NOT NULL,
    `details` VARCHAR(500) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_email_logs_notification` (`notification_id`),
    KEY `idx_email_logs_event` (`event`, `created_at`),
    KEY `idx_email_logs_level` (`level`, `created_at`),
    CONSTRAINT `fk_email_logs_notification` FOREIGN KEY (`notification_id`) REFERENCES `email_notifications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Requisições aceitas pelo endpoint: impede repetição (nonce) e mede a última consulta
CREATE TABLE IF NOT EXISTS `email_reader_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nonce` CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `messages_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_reader_nonce` (`nonce`),
    KEY `idx_reader_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('003_pagbank_email_reader');
