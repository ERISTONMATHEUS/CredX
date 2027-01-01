<?php
declare(strict_types=1);

use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\ChargeController;
use App\Controllers\ClientController;
use App\Controllers\ContractController;
use App\Controllers\DashboardController;
use App\Controllers\EmailReaderController;
use App\Controllers\FinanceController;
use App\Controllers\InstallmentController;
use App\Controllers\LoanController;
use App\Controllers\PagBankWebhookController;
use App\Controllers\ReportController;
use App\Controllers\SettingController;
use App\Controllers\UserController;
use App\Helpers\Router;

return static function (Router $router): void {
    // Raiz
    $router->get('/', [DashboardController::class, 'index'], ['auth']);
    $router->get('/dashboard', [DashboardController::class, 'index'], ['auth']);

    // Autenticação e Configuração Inicial
    $router->get('/setup', [AuthController::class, 'showSetup'], ['guest']);
    $router->post('/setup', [AuthController::class, 'storeSetup'], ['guest', 'csrf']);
    $router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $router->post('/login', [AuthController::class, 'login'], ['guest', 'csrf']);
    $router->post('/logout', [AuthController::class, 'logout'], ['auth', 'csrf']);

    // Clientes
    $router->get('/clients', [ClientController::class, 'index'], ['auth']);
    $router->get('/clients/create', [ClientController::class, 'create'], ['auth']);
    $router->post('/api/clients/search', [ClientController::class, 'searchApi'], ['auth', 'csrf']);
    $router->post('/clients/store', [ClientController::class, 'store'], ['auth', 'csrf']);
    $router->get('/clients/{id}', [ClientController::class, 'show'], ['auth']);
    $router->get('/clients/{id}/edit', [ClientController::class, 'edit'], ['auth']);
    $router->post('/clients/{id}/update', [ClientController::class, 'update'], ['auth', 'csrf']);

    // Empréstimos & Simulador & Renegociação & Quitação Antecipada
    $router->get('/loans', [LoanController::class, 'index'], ['auth']);
    $router->get('/loans/create', [LoanController::class, 'create'], ['auth']);
    $router->post('/api/loans/simulate', [LoanController::class, 'simulateApi'], ['auth', 'csrf']);
    $router->post('/loans/store', [LoanController::class, 'store'], ['auth', 'csrf']);
    $router->get('/loans/{id}', [LoanController::class, 'show'], ['auth']);
    $router->post('/loans/{id}/approve', [LoanController::class, 'approve'], ['auth', 'csrf']);
    $router->post('/loans/{id}/formalize', [LoanController::class, 'formalize'], ['auth', 'csrf']);
    $router->post('/loans/{id}/disburse', [LoanController::class, 'disburse'], ['auth', 'csrf']);
    $router->post('/loans/{id}/contract', [LoanController::class, 'generateContract'], ['auth', 'csrf']);
    $router->post('/api/loans/{id}/early-payoff-simulate', [LoanController::class, 'earlyPayoffSimulate'], ['auth', 'csrf']);
    $router->post('/loans/{id}/early-payoff', [LoanController::class, 'earlyPayoffConfirm'], ['auth', 'csrf']);
    $router->get('/loans/{id}/renegotiate', [LoanController::class, 'renegotiateForm'], ['auth']);
    $router->post('/loans/{id}/renegotiate', [LoanController::class, 'renegotiateStore'], ['auth', 'csrf']);
    $router->post('/loans/{id}/cancel', [LoanController::class, 'cancel'], ['auth', 'csrf']);

    // Parcelas e Recebimentos
    $router->get('/installments', [InstallmentController::class, 'index'], ['auth']);
    $router->get('/installments/{id}', [InstallmentController::class, 'show'], ['auth']);
    $router->post('/installments/{id}/pay', [InstallmentController::class, 'pay'], ['auth', 'csrf']);
    $router->post('/payments/{id}/reverse', [InstallmentController::class, 'reversePayment'], ['auth', 'csrf', 'role:admin,manager']);

    // Financeiro e Fluxo de Caixa (Ledger)
    $router->get('/finance', [FinanceController::class, 'index'], ['auth']);
    $router->post('/finance/entry', [FinanceController::class, 'storeEntry'], ['auth', 'csrf', 'role:admin,manager']);
    $router->post('/finance/reverse/{id}', [FinanceController::class, 'reverse'], ['auth', 'csrf', 'role:admin']);

    // Contratos
    $router->get('/contracts', [ContractController::class, 'index'], ['auth']);
    $router->get('/contracts/{id}', [ContractController::class, 'show'], ['auth']);
    $router->get('/contracts/{id}/pdf', [ContractController::class, 'downloadPdf'], ['auth']);
    $router->post('/loans/{id}/contracts/regenerate', [ContractController::class, 'regenerate'], ['auth', 'csrf']);

    // Cobranças (CRX) e Leitor de E-mails do PagBank
    $router->get('/charges', [ChargeController::class, 'index'], ['auth']);
    $router->post('/charges/store', [ChargeController::class, 'store'], ['auth', 'csrf']);
    $router->get('/charges/emails', [EmailReaderController::class, 'index'], ['auth', 'role:admin,manager']);
    $router->post('/charges/emails/fetch-ticket', [EmailReaderController::class, 'fetchTicket'], ['auth', 'csrf', 'role:admin']);
    $router->post('/charges/emails/import', [EmailReaderController::class, 'import'], ['auth', 'csrf', 'role:admin']);
    $router->get('/charges/emails/{id}', [EmailReaderController::class, 'show'], ['auth', 'role:admin,manager']);
    $router->post('/charges/emails/{id}/confirm', [EmailReaderController::class, 'confirm'], ['auth', 'csrf', 'role:admin']);
    $router->post('/charges/emails/{id}/reject', [EmailReaderController::class, 'reject'], ['auth', 'csrf', 'role:admin']);
    $router->post('/charges/emails/{id}/reassess', [EmailReaderController::class, 'reassess'], ['auth', 'csrf', 'role:admin']);
    $router->post('/charges/emails/{id}/associate', [EmailReaderController::class, 'associate'], ['auth', 'csrf', 'role:admin']);
    $router->post('/charges/{id}/link', [ChargeController::class, 'link'], ['auth', 'csrf']);
    $router->post('/charges/{id}/cancel', [ChargeController::class, 'cancel'], ['auth', 'csrf']);
    // Sem sessão: autenticado por assinatura HMAC no próprio controller
    $router->post('/api/pagbank/email-notifications', [PagBankWebhookController::class, 'receive']);

    // Relatórios
    $router->get('/reports', [ReportController::class, 'index'], ['auth']);

    // Usuários e Permissões
    $router->get('/users', [UserController::class, 'index'], ['auth', 'role:admin']);
    $router->post('/users/store', [UserController::class, 'store'], ['auth', 'csrf', 'role:admin']);
    $router->post('/users/{id}/update', [UserController::class, 'update'], ['auth', 'csrf', 'role:admin']);

    // Configurações
    $router->get('/settings', [SettingController::class, 'index'], ['auth', 'role:admin']);
    $router->post('/settings/update', [SettingController::class, 'update'], ['auth', 'csrf', 'role:admin']);
    $router->post('/settings/backup', [SettingController::class, 'backup'], ['auth', 'csrf', 'role:admin']);

    // Auditoria
    $router->get('/audit', [AuditController::class, 'index'], ['auth', 'role:admin,manager']);
};
