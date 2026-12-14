# CredX — ERP Financeiro de Gestão de Empréstimos

O **CredX** é um sistema web completo em **PHP 8.2+ (MVC)** e **MySQL 8 / MariaDB**, projetado para administração profissional de operações de empréstimos com capital próprio, compatível com hospedagem compartilhada (incluindo **ProFreeHost**) e instalável como **PWA**.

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
/xplus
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
│   ├── check_env.php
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

## 3. Instalação no ProFreeHost (Passo a Passo)

1. **Criar o Banco de Dados**:
   - No painel do ProFreeHost (VistaPanel), acesse **MySQL Databases**, crie o banco (ex: `if0_xxxxx_xplus`) e anote `Host`, `Database`, `Username` e `Password`.
2. **Importar o Schema SQL**:
   - Abra o **phpMyAdmin**, selecione o banco criado e importe o arquivo `database/install.sql`.
   - *(Opcional — apenas ambiente de testes)*: importe `database/seeds/demo_seed.sql` para carregar dois clientes marcados como `[DEMO]`.
3. **Configurar Credenciais**:
   - Copie `config/env.example.php` para `config/env.php` e preencha os dados reais do MySQL.
   - Defina `'debug' => false` e `'force_https' => true` (quando o SSL estiver ativo).
4. **Enviar Arquivos via FTP / File Manager**:
   - Envie toda a pasta `xplus` (ou seu conteúdo) para dentro de `/htdocs/` no servidor ProFreeHost.
   - Os arquivos `.htaccess` na raiz e nos diretórios internos bloqueiam automaticamente o acesso HTTP direto a `app/`, `config/`, `database/`, `routes/`, `storage/` e `tests/`.
5. **Verificar Compatibilidade do Servidor**:
   - Antes de finalizar, habilite temporariamente `'enable_install_check' => true` em `config/env.php`, acesse `https://seudominio/check_env.php` para confirmar as versões reais de PHP e MySQL e depois volte para `false`.
6. **Criar o Administrador Principal (`/setup`)**:
   - Acesse a URL do sistema. Como a tabela `users` inicia vazia, o CredX abrirá automaticamente a tela `/setup` para cadastrar o administrador com senha forte e informar o capital inicial em caixa.

---

## 4. Manutenção, Backup e Atualizações

- **Novas migrações SQL**: adicione arquivos numerados em `database/migrations/` e registre na tabela `schema_migrations`.
- **Logs de erro e auditoria**: logs técnicos ficam em `storage/logs/app-YYYY-MM-DD.log` e eventos operacionais na tabela `audit_logs`.
- **Contratos PDF**: armazenados em `storage/contracts/` com acesso HTTP bloqueado via `.htaccess`, sendo servidos apenas a usuários autenticados por `/contracts/{id}/pdf`.
- **Testes unitários locais**: quando tiver PHP CLI disponível, execute:
  ```bash
  php tests/run_tests.php
  ```
