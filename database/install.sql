-- ============================================================================
-- CredX ERP Financeiro - Script Único de Instalação (phpMyAdmin / MySQL 8+)
-- Importe este arquivo diretamente no banco de dados selecionado no phpMyAdmin.
-- Após importar, acesse a URL do sistema para criar o usuário administrador
-- na tela inicial de configuração (/setup).
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(150) NOT NULL,
    `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_schema_migrations_name` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`, `description`) VALUES
('company_name', 'CredX Gestão Financeira', 'company', 'Nome fantasia exibido nos contratos e relatórios'),
('company_document', '', 'company', 'CPF ou CNPJ do credor/administrador'),
('company_city', 'São Paulo/SP', 'company', 'Cidade/UF para foro contratual'),
('company_address', '', 'company', 'Endereço comercial para contratos'),
('company_phone', '', 'company', 'Telefone de contato'),
('default_late_fee_rate', '0.0000', 'financial', 'Sugestão padrão de multa por atraso (%) configurável por contrato'),
('default_daily_mora_rate', '0.0000', 'financial', 'Sugestão padrão de juros de mora ao dia (%) configurável por contrato'),
('default_early_payoff_discount_rate', '0.0000', 'financial', 'Desconto padrão sobre juros futuros na quitação antecipada (%)'),
('default_allocation_order', 'fine_mora_interest_principal', 'financial', 'Ordem padrão de abatimento nos recebimentos'),
('contract_default_clauses', '["1. OBJETO: O CREDOR concede ao DEVEDOR empréstimo pessoal/comercial nas condições financeiras discriminadas no quadro resumo deste instrumento.", "2. PAGAMENTO: As parcelas deverão ser quitadas nas respectivas datas de vencimento pelos meios acordados entre as partes.", "3. ATRASO E ENCARGOS: Em caso de impontualidade, incidirão exclusivamente os encargos expressamente pactuados neste contrato, respeitados os limites legais aplicáveis.", "4. QUITAÇÃO ANTECIPADA: É facultado ao DEVEDOR solicitar a liquidação antecipada do saldo devedor, com abatimento proporcional dos juros futuros quando aplicável.", "5. TRATAMENTO DE DADOS (LGPD): Os dados pessoais do DEVEDOR serão tratados exclusivamente para execução deste contrato e cumprimento de obrigações legais.", "6. FORO: Fica eleito o foro da comarca indicada neste instrumento para dirimir eventuais controvérsias."]', 'contracts', 'Cláusulas padrão editáveis dos contratos'),
('whatsapp_integration_enabled', '0', 'integrations', 'Preparado para futura integração com WhatsApp'),
('esignature_provider', 'none', 'integrations', 'Provedor futuro de assinatura eletrônica (none, clicksign, d4sign, zapsign)');

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('001_initial_schema'), ('002_seed_defaults');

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

-- ============================================================================
-- CredX - Migração 005: número do contrato CRX-AAAAMM-DD-ID (ID com 5 dígitos)
-- Requer a 004. Importe uma única vez, depois de fazer backup.
-- O número do contrato é o nome do produto no PagBank; um contrato pode ter cobranças de várias parcelas.
-- ============================================================================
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

SET FOREIGN_KEY_CHECKS = 1;
