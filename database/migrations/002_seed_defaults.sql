-- ============================================================================
-- CredX ERP Financeiro - Migração 002: Configurações Padrão
-- O administrador principal será criado com segurança na tela /setup no
-- primeiro acesso ao sistema (quando a tabela users estiver vazia).
-- ============================================================================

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

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES ('002_seed_defaults');
