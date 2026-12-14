-- ============================================================================
-- CredX ERP Financeiro - Dados Demonstrativos (OPCIONAL / SOMENTE TESTES)
-- ATENÇÃO: Todos os registros abaixo possuem is_demo = 1 e prefixo [DEMO].
-- NÃO importe este arquivo em ambiente de produção real.
-- ============================================================================

INSERT INTO `clients` (`full_name`, `cpf`, `phone`, `whatsapp`, `email`, `city`, `state`, `notes`, `is_demo`)
VALUES
('[DEMO] Carlos Eduardo Silva', '52998224725', '(11) 98765-4321', '5511987654321', 'carlos.demo@example.com', 'São Paulo', 'SP', 'Registro demonstrativo para validação.', 1),
('[DEMO] Mariana Souza Costa', '15350946056', '(11) 97654-3210', '5511976543210', 'mariana.demo@example.com', 'Campinas', 'SP', 'Registro demonstrativo para validação.', 1);
