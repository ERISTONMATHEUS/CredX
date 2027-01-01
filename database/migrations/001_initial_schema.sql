-- ============================================================================
-- CredX ERP Financeiro - Migração 001: Schema Relacional Inicial
-- Compatível com MySQL 8.0+ e MariaDB 10.4+/11.4+ (importação pelo phpMyAdmin)
-- Todos os valores monetários são armazenados em CENTAVOS (BIGINT).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Controle de versões de migração
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(150) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_schema_migrations_name` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1. Usuários e Permissões (preparado para expansão multiusuário)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(190) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'manager', 'operator', 'viewer') NOT NULL DEFAULT 'admin',
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `failed_login_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL DEFAULT NULL,
    `last_login_at` DATETIME NULL DEFAULT NULL,
    `last_login_ip` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_email` (`email`),
    KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Log de Tentativas de Login (Segurança / Rate Limit)
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(190) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_email_time` (`email`, `attempted_at`),
    KEY `idx_login_attempts_ip_time` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Clientes (LGPD: dados pessoais restritos ao administrador autorizado)
CREATE TABLE IF NOT EXISTS `clients` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `full_name` VARCHAR(180) NOT NULL,
    `cpf` CHAR(11) NOT NULL,
    `rg` VARCHAR(30) NULL DEFAULT NULL,
    `birth_date` DATE NULL DEFAULT NULL,
    `phone` VARCHAR(30) NULL DEFAULT NULL,
    `whatsapp` VARCHAR(30) NULL DEFAULT NULL,
    `email` VARCHAR(190) NULL DEFAULT NULL,
    `cep` VARCHAR(12) NULL DEFAULT NULL,
    `address` VARCHAR(200) NULL DEFAULT NULL,
    `address_number` VARCHAR(30) NULL DEFAULT NULL,
    `complement` VARCHAR(120) NULL DEFAULT NULL,
    `neighborhood` VARCHAR(120) NULL DEFAULT NULL,
    `city` VARCHAR(120) NULL DEFAULT NULL,
    `state` CHAR(2) NULL DEFAULT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_clients_cpf` (`cpf`),
    KEY `idx_clients_name` (`full_name`),
    KEY `idx_clients_whatsapp` (`whatsapp`),
    KEY `idx_clients_deleted_at` (`deleted_at`),
    CONSTRAINT `fk_clients_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Simulações de Empréstimo (histórico de simulações realizadas)
CREATE TABLE IF NOT EXISTS `loan_simulations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `client_id` INT UNSIGNED NULL DEFAULT NULL,
    `principal_cents` BIGINT NOT NULL,
    `interest_rate` DECIMAL(8,4) NOT NULL,
    `calculation_mode` ENUM('simple', 'price', 'sac', 'custom') NOT NULL,
    `installments_count` INT UNSIGNED NOT NULL,
    `periodicity` ENUM('weekly', 'biweekly', 'monthly', 'custom') NOT NULL DEFAULT 'monthly',
    `custom_days` INT UNSIGNED NULL DEFAULT NULL,
    `first_due_date` DATE NOT NULL,
    `total_interest_cents` BIGINT NOT NULL,
    `total_amount_cents` BIGINT NOT NULL,
    `calculation_memory_json` LONGTEXT NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_simulations_client` (`client_id`),
    KEY `idx_simulations_created_at` (`created_at`),
    CONSTRAINT `fk_simulations_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_simulations_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Empréstimos
CREATE TABLE IF NOT EXISTS `loans` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `loan_code` VARCHAR(32) NOT NULL,
    `client_id` INT UNSIGNED NOT NULL,
    `parent_loan_id` INT UNSIGNED NULL DEFAULT NULL,
    `simulation_id` INT UNSIGNED NULL DEFAULT NULL,
    `requested_amount_cents` BIGINT NOT NULL,
    `approved_amount_cents` BIGINT NOT NULL,
    `interest_rate` DECIMAL(8,4) NOT NULL,
    `calculation_mode` ENUM('simple', 'price', 'sac', 'custom') NOT NULL DEFAULT 'price',
    `installments_count` INT UNSIGNED NOT NULL,
    `periodicity` ENUM('weekly', 'biweekly', 'monthly', 'custom') NOT NULL DEFAULT 'monthly',
    `custom_days` INT UNSIGNED NULL DEFAULT NULL,
    `contract_date` DATE NOT NULL,
    `first_due_date` DATE NOT NULL,
    `maturity_date` DATE NOT NULL,
    `late_fee_rate` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `daily_late_interest_rate` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `early_payoff_discount_rate` DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    `payment_allocation_order` ENUM('fine_mora_interest_principal', 'interest_fine_mora_principal', 'principal_first') NOT NULL DEFAULT 'fine_mora_interest_principal',
    `status` ENUM('draft', 'approved', 'formalized', 'active', 'renegotiated', 'paid_off', 'cancelled') NOT NULL DEFAULT 'draft',
    `formalized_at` DATETIME NULL DEFAULT NULL,
    `formalized_by` INT UNSIGNED NULL DEFAULT NULL,
    `disbursed_at` DATETIME NULL DEFAULT NULL,
    `disbursed_by` INT UNSIGNED NULL DEFAULT NULL,
    `paid_off_at` DATETIME NULL DEFAULT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `calculation_memory_json` LONGTEXT NULL DEFAULT NULL,
    `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_loans_code` (`loan_code`),
    KEY `idx_loans_client_status` (`client_id`, `status`),
    KEY `idx_loans_status` (`status`),
    KEY `idx_loans_parent` (`parent_loan_id`),
    KEY `idx_loans_contract_date` (`contract_date`),
    CONSTRAINT `fk_loans_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_loans_parent` FOREIGN KEY (`parent_loan_id`) REFERENCES `loans` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_loans_simulation` FOREIGN KEY (`simulation_id`) REFERENCES `loan_simulations` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_loans_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_loans_formalized_by` FOREIGN KEY (`formalized_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_loans_disbursed_by` FOREIGN KEY (`disbursed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Parcelas dos Empréstimos
CREATE TABLE IF NOT EXISTS `loan_installments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `loan_id` INT UNSIGNED NOT NULL,
    `installment_number` INT UNSIGNED NOT NULL,
    `due_date` DATE NOT NULL,
    `principal_cents` BIGINT NOT NULL,
    `interest_cents` BIGINT NOT NULL,
    `original_amount_cents` BIGINT NOT NULL,
    `paid_principal_cents` BIGINT NOT NULL DEFAULT 0,
    `paid_interest_cents` BIGINT NOT NULL DEFAULT 0,
    `paid_fine_cents` BIGINT NOT NULL DEFAULT 0,
    `paid_mora_cents` BIGINT NOT NULL DEFAULT 0,
    `paid_total_cents` BIGINT NOT NULL DEFAULT 0,
    `discount_cents` BIGINT NOT NULL DEFAULT 0,
    `status` ENUM('pending', 'overdue', 'partial', 'paid', 'renegotiated', 'cancelled') NOT NULL DEFAULT 'pending',
    `paid_at` DATETIME NULL DEFAULT NULL,
    `renegotiated_at` DATETIME NULL DEFAULT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_installment_loan_num` (`loan_id`, `installment_number`),
    KEY `idx_installments_due_status` (`due_date`, `status`),
    KEY `idx_installments_status` (`status`),
    CONSTRAINT `fk_installments_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Pagamentos / Recebimentos
CREATE TABLE IF NOT EXISTS `payments` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `payment_code` VARCHAR(32) NOT NULL,
    `loan_id` INT UNSIGNED NOT NULL,
    `installment_id` INT UNSIGNED NULL DEFAULT NULL,
    `client_id` INT UNSIGNED NOT NULL,
    `payment_type` ENUM('installment', 'partial', 'early_payoff', 'renegotiation_entry') NOT NULL DEFAULT 'installment',
    `amount_cents` BIGINT NOT NULL,
    `allocated_fine_cents` BIGINT NOT NULL DEFAULT 0,
    `allocated_mora_cents` BIGINT NOT NULL DEFAULT 0,
    `allocated_interest_cents` BIGINT NOT NULL DEFAULT 0,
    `allocated_principal_cents` BIGINT NOT NULL DEFAULT 0,
    `discount_cents` BIGINT NOT NULL DEFAULT 0,
    `payment_method` ENUM('pix', 'cash', 'bank_transfer', 'card', 'boleto', 'other') NOT NULL DEFAULT 'pix',
    `payment_date` DATETIME NOT NULL,
    `reference_code` VARCHAR(100) NULL DEFAULT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `calculation_memory_json` LONGTEXT NULL DEFAULT NULL,
    `status` ENUM('confirmed', 'reversed') NOT NULL DEFAULT 'confirmed',
    `reversed_by_payment_id` INT UNSIGNED NULL DEFAULT NULL,
    `reversed_at` DATETIME NULL DEFAULT NULL,
    `reversed_by` INT UNSIGNED NULL DEFAULT NULL,
    `reversal_reason` TEXT NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_payments_code` (`payment_code`),
    KEY `idx_payments_loan` (`loan_id`),
    KEY `idx_payments_installment` (`installment_id`),
    KEY `idx_payments_client` (`client_id`),
    KEY `idx_payments_date_status` (`payment_date`, `status`),
    CONSTRAINT `fk_payments_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payments_installment` FOREIGN KEY (`installment_id`) REFERENCES `loan_installments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payments_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payments_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_payments_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Despesas Operacionais
CREATE TABLE IF NOT EXISTS `expenses` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `expense_code` VARCHAR(32) NOT NULL,
    `category` VARCHAR(80) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `amount_cents` BIGINT NOT NULL,
    `expense_date` DATE NOT NULL,
    `payment_method` ENUM('pix', 'cash', 'bank_transfer', 'card', 'boleto', 'other') NOT NULL DEFAULT 'pix',
    `supplier` VARCHAR(150) NULL DEFAULT NULL,
    `notes` TEXT NULL DEFAULT NULL,
    `status` ENUM('confirmed', 'reversed') NOT NULL DEFAULT 'confirmed',
    `reversed_at` DATETIME NULL DEFAULT NULL,
    `reversed_by` INT UNSIGNED NULL DEFAULT NULL,
    `reversal_reason` TEXT NULL DEFAULT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_expenses_code` (`expense_code`),
    KEY `idx_expenses_date_status` (`expense_date`, `status`),
    KEY `idx_expenses_category` (`category`),
    CONSTRAINT `fk_expenses_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_expenses_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Renegociações
CREATE TABLE IF NOT EXISTS `renegotiations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `renegotiation_code` VARCHAR(32) NOT NULL,
    `original_loan_id` INT UNSIGNED NOT NULL,
    `new_loan_id` INT UNSIGNED NOT NULL,
    `client_id` INT UNSIGNED NOT NULL,
    `outstanding_principal_cents` BIGINT NOT NULL,
    `accrued_interest_cents` BIGINT NOT NULL,
    `accrued_fine_cents` BIGINT NOT NULL,
    `accrued_mora_cents` BIGINT NOT NULL,
    `discount_cents` BIGINT NOT NULL DEFAULT 0,
    `total_debt_cents` BIGINT NOT NULL,
    `entry_payment_cents` BIGINT NOT NULL DEFAULT 0,
    `new_principal_cents` BIGINT NOT NULL,
    `new_interest_rate` DECIMAL(8,4) NOT NULL,
    `new_calculation_mode` ENUM('simple', 'price', 'sac', 'custom') NOT NULL,
    `new_installments_count` INT UNSIGNED NOT NULL,
    `new_periodicity` ENUM('weekly', 'biweekly', 'monthly', 'custom') NOT NULL,
    `new_first_due_date` DATE NOT NULL,
    `justification` TEXT NOT NULL,
    `calculation_memory_json` LONGTEXT NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_renegotiations_code` (`renegotiation_code`),
    KEY `idx_reneg_original_loan` (`original_loan_id`),
    KEY `idx_reneg_new_loan` (`new_loan_id`),
    KEY `idx_reneg_client` (`client_id`),
    CONSTRAINT `fk_reneg_original_loan` FOREIGN KEY (`original_loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_reneg_new_loan` FOREIGN KEY (`new_loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_reneg_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_reneg_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Livro de Movimentações Financeiras (LEDGER IMUTÁVEL)
CREATE TABLE IF NOT EXISTS `financial_transactions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tx_code` VARCHAR(36) NOT NULL,
    `category` ENUM(
        'initial_capital',
        'capital_injection',
        'capital_withdrawal',
        'loan_disbursement',
        'principal_receipt',
        'interest_receipt',
        'fine_receipt',
        'mora_receipt',
        'operational_expense',
        'authorized_adjustment',
        'reversal'
    ) NOT NULL,
    `direction` ENUM('in', 'out') NOT NULL,
    `amount_cents` BIGINT NOT NULL,
    `balance_after_cents` BIGINT NOT NULL,
    `loan_id` INT UNSIGNED NULL DEFAULT NULL,
    `installment_id` INT UNSIGNED NULL DEFAULT NULL,
    `payment_id` INT UNSIGNED NULL DEFAULT NULL,
    `expense_id` INT UNSIGNED NULL DEFAULT NULL,
    `renegotiation_id` INT UNSIGNED NULL DEFAULT NULL,
    `related_transaction_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `origin_label` VARCHAR(150) NOT NULL,
    `destination_label` VARCHAR(150) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `justification` TEXT NULL DEFAULT NULL,
    `occurred_at` DATETIME NOT NULL,
    `created_by` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ft_tx_code` (`tx_code`),
    KEY `idx_ft_category_occurred` (`category`, `occurred_at`),
    KEY `idx_ft_direction_occurred` (`direction`, `occurred_at`),
    KEY `idx_ft_occurred_at` (`occurred_at`),
    KEY `idx_ft_loan` (`loan_id`),
    KEY `idx_ft_payment` (`payment_id`),
    KEY `idx_ft_expense` (`expense_id`),
    CONSTRAINT `fk_ft_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_installment` FOREIGN KEY (`installment_id`) REFERENCES `loan_installments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_renegotiation` FOREIGN KEY (`renegotiation_id`) REFERENCES `renegotiations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_related` FOREIGN KEY (`related_transaction_id`) REFERENCES `financial_transactions` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_ft_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Contratos (versionamento e preparo para assinatura eletrônica)
CREATE TABLE IF NOT EXISTS `contracts` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `contract_code` VARCHAR(36) NOT NULL,
    `loan_id` INT UNSIGNED NOT NULL,
    `client_id` INT UNSIGNED NOT NULL,
    `version` INT UNSIGNED NOT NULL DEFAULT 1,
    `title` VARCHAR(200) NOT NULL,
    `clauses_json` LONGTEXT NOT NULL,
    `rendered_html` LONGTEXT NOT NULL,
    `pdf_path` VARCHAR(255) NULL DEFAULT NULL,
    `signature_status` ENUM('unsigned', 'pending_signature', 'signed', 'cancelled') NOT NULL DEFAULT 'unsigned',
    `signature_provider` VARCHAR(80) NULL DEFAULT NULL,
    `signature_external_id` VARCHAR(150) NULL DEFAULT NULL,
    `signed_at` DATETIME NULL DEFAULT NULL,
    `generated_by` INT UNSIGNED NULL DEFAULT NULL,
    `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_contracts_code` (`contract_code`),
    KEY `idx_contracts_loan_version` (`loan_id`, `version`),
    KEY `idx_contracts_client` (`client_id`),
    CONSTRAINT `fk_contracts_loan` FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_contracts_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_contracts_user` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Auditoria Completa
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NULL DEFAULT NULL,
    `action` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(80) NOT NULL,
    `entity_id` VARCHAR(64) NULL DEFAULT NULL,
    `summary` VARCHAR(255) NOT NULL,
    `old_values_json` LONGTEXT NULL DEFAULT NULL,
    `new_values_json` LONGTEXT NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_entity` (`entity_type`, `entity_id`),
    KEY `idx_audit_action` (`action`),
    KEY `idx_audit_created_at` (`created_at`),
    KEY `idx_audit_user` (`user_id`),
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Configurações do Sistema
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL DEFAULT NULL,
    `setting_group` VARCHAR(50) NOT NULL DEFAULT 'general',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `updated_by` INT UNSIGNED NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_settings_key` (`setting_key`),
    KEY `idx_settings_group` (`setting_group`),
    CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('001_initial_schema');

SET FOREIGN_KEY_CHECKS = 1;
