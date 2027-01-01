# CredX — ERP Financeiro de Gestão de Empréstimos

O **CredX** é um sistema web completo em **PHP 8.2+ (MVC)** e **MySQL 8 / MariaDB**, projetado para administração profissional de operações de empréstimos com capital próprio, compatível com hospedagem compartilhada (Apache ou LiteSpeed) e instalável como **PWA**.

---

## 1. Arquitetura e Módulos

- **Dashboard**: indicadores independentes sem dupla contagem (`Em Caixa`, `A Receber`, `Em Atraso`), gráficos Chart.js, vencimentos e atividades recentes.
- **Clientes**: cadastro completo com validação matemática de CPF, bloqueio de duplicidade, busca rápida, histórico de pagamentos e identificação de inadimplência.
- **Empréstimos & Simulador**: modalidades **Juros Simples**, **Tabela Price**, **Sistema SAC** e **Cálculo Personalizado**, com memória de cálculo persistida e fluxo controlado (`Rascunho → Aprovado → Formalizado → Ativo/Liberado`).
- **Parcelas e Recebimentos**: baixa integral ou parcial, múltiplos pagamentos por parcela, multa e juros de mora configuráveis por contrato e ordem de abatimento parametrizável.
- **Quitação Antecipada & Renegociação**: simulação prévia sem alterar o banco, desconto configurável sobre juros futuros, preservação integral do histórico anterior e rastreabilidade (`parent_loan_id`).
- **Financeiro & Livro Razão (Ledger)**: todas as alterações de saldo passam por `financial_transactions` com transações `PDO` atômicas (`FOR UPDATE`), estorno por contra-lançamento e separação contábil entre principal, juros, encargos e despesas.
- **Contratos & Relatórios**: geração real de PDF em PHP puro (`SimplePdf`, sem Composer) e exportação CSV/PDF para 11 relatórios gerenciais.
- **Segurança & Auditoria**: `password_hash`, CSRF em formulários e APIs, proteção contra força bruta (`login_attempts`), headers HTTP, bloqueio `.htaccess` e logs em `audit_logs`.

---

## 2. Estrutura de Pastas

```text
/credx
├── app/
│   ├── Controllers/
│   ├── Helpers/
│   ├── Middleware/
│   ├── Models/
│   ├── Services/
│   └── Views/
├── config/
│   ├── app.php
│   ├── database.php
│   ├── env.example.php
│   └── security.php
├── database/
│   ├── install.sql
│   ├── migrations/
│   └── seeds/demo_seed.sql
├── public/
│   ├── assets/
│   ├── index.php
│   ├── manifest.json
│   ├── offline.html
│   └── service-worker.js
├── routes/
│   └── web.php
├── storage/
│   ├── contracts/
│   └── logs/
├── tests/
│   └── run_tests.php
└── .htaccess
```

---

## 3. Instalação

Requisitos: PHP 8.2+ com `pdo_mysql`, `mbstring`, `openssl` e `iconv`; MySQL 8 ou MariaDB 10.4+; HTTPS na hospedagem.

1. Crie um banco MySQL no painel da hospedagem e importe `database/install.sql` pelo phpMyAdmin.
2. Copie `config/env.example.php` para `config/env.php` e preencha os dados do banco e a `setup_key`.
   Recomendado: renomeie para `credx-env.php` e mova para a pasta acima do sistema (veja `SEGURANCA.txt`).
3. Envie os arquivos para a pasta pública (`public_html`), ative o SSL e use `'force_https' => true`.
4. Abra o site e crie o administrador em `/setup`, informando a `setup_key`.
5. Agende `cron/backup.php` uma vez por dia, se a hospedagem oferecer Cron Jobs.

Para testar no computador, use o XAMPP com `'env' => 'local'` e somente dados fictícios.
O leitor de e-mails do PagBank está documentado em `integrations/pagbank-email/LEIA-ME.txt`.

---

## 4. Manutenção, Backup e Atualizações

- **Novas migrações SQL**: adicione arquivos numerados em `database/migrations/` e registre na tabela `schema_migrations`.
- **Logs de erro e auditoria**: logs técnicos ficam em `storage/logs/app-YYYY-MM-DD.log` e eventos operacionais na tabela `audit_logs`.
- **Contratos PDF**: armazenados em `storage/contracts/` com acesso HTTP bloqueado via `.htaccess`, sendo servidos apenas a usuários autenticados por `/contracts/{id}/pdf`.
- **Testes unitários locais**: quando tiver PHP CLI disponível, execute:
  ```bash
  php tests/run_tests.php
  ```
