-- ============================================================================
-- CredX - Migração 005: número do contrato CRX-AAAAMM-DD-ID (ID com 5 dígitos)
-- Requer a 004. Importe uma única vez, depois de fazer backup.
-- O número do contrato é o nome do produto no PagBank; um contrato pode ter cobranças de várias parcelas.
-- ============================================================================
SET NAMES utf8mb4;

ALTER TABLE `charges`
    DROP INDEX `uk_charges_code`,
    MODIFY COLUMN `charge_code` VARCHAR(32) NULL DEFAULT NULL COMMENT 'Número do contrato',
    ADD KEY `idx_charges_code` (`charge_code`, `status`);

ALTER TABLE `email_notifications`
    MODIFY COLUMN `crx_code` VARCHAR(32) NULL DEFAULT NULL;

-- Contratos já cadastrados recebem o novo número; o anterior fica nas observações
UPDATE `loans` SET
    `notes` = CONCAT_WS('\n', NULLIF(`notes`, ''), CONCAT('Número anterior: ', `loan_code`)),
    `loan_code` = CONCAT('CRX-', DATE_FORMAT(`contract_date`, '%Y%m-%d-'), LPAD(`id`, GREATEST(5, CHAR_LENGTH(`id`)), '0'))
WHERE `loan_code` LIKE 'EMP-%';

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('005_contract_number_crx');
