-- ============================================================================
-- CredX - Migração 004: estados, tarifa, identificador e duplicidade do leitor PagBank
-- Requer a 003. Importe uma única vez, depois de fazer backup.
-- ============================================================================
SET NAMES utf8mb4;

ALTER TABLE `charges`
    ADD COLUMN `pagbank_identifier` VARCHAR(100) NULL DEFAULT NULL COMMENT 'Associação feita na análise manual' AFTER `payment_link`,
    ADD UNIQUE KEY `uk_charges_pagbank_identifier` (`pagbank_identifier`);

ALTER TABLE `email_notifications`
    MODIFY COLUMN `status` VARCHAR(30) NOT NULL DEFAULT 'RECEBIDO',
    DROP COLUMN `body_encrypted`,
    ADD COLUMN `rfc_message_id` VARCHAR(250) CHARACTER SET ascii COLLATE ascii_bin NULL DEFAULT NULL COMMENT 'Cabeçalho Message-ID' AFTER `message_id`,
    ADD COLUMN `pagbank_identifier` VARCHAR(100) NULL DEFAULT NULL AFTER `external_id`,
    ADD COLUMN `fee_cents` BIGINT NULL DEFAULT NULL AFTER `amount_cents`,
    ADD COLUMN `net_cents` BIGINT NULL DEFAULT NULL AFTER `fee_cents`,
    ADD COLUMN `status_reason` VARCHAR(255) NOT NULL DEFAULT '' AFTER `status`,
    ADD COLUMN `attempts` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `status_reason`,
    ADD COLUMN `confirmed_identifier` VARCHAR(100) NULL DEFAULT NULL AFTER `confirmed_external_id`,
    MODIFY COLUMN `amount_cents` BIGINT NULL DEFAULT NULL COMMENT 'Valor bruto (Subtotal)',
    ADD UNIQUE KEY `uk_email_rfc_message` (`rfc_message_id`),
    ADD UNIQUE KEY `uk_email_confirmed_identifier` (`confirmed_identifier`),
    ADD KEY `idx_email_external` (`external_id`),
    ADD KEY `idx_email_identifier` (`pagbank_identifier`);

UPDATE `email_notifications` SET `status` = CASE `status`
    WHEN 'awaiting' THEN 'AGUARDANDO_CONFIRMACAO'
    WHEN 'unrecognized' THEN 'AGUARDANDO_IDENTIFICACAO'
    WHEN 'ignored' THEN 'IGNORADO'
    WHEN 'rejected' THEN 'IGNORADO'
    WHEN 'duplicate' THEN 'DUPLICADO'
    WHEN 'confirmed' THEN 'CONCILIADO'
    ELSE `status` END;

ALTER TABLE `email_notifications`
    MODIFY COLUMN `status` ENUM('RECEBIDO', 'ANALISADO', 'AGUARDANDO_IDENTIFICACAO', 'AGUARDANDO_CONFIRMACAO', 'CONCILIADO', 'DIVERGENCIA', 'DUPLICADO', 'ERRO', 'IGNORADO') NOT NULL DEFAULT 'RECEBIDO';

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('004_pagbank_notification_states');
