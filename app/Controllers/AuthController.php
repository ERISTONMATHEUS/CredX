<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Models\SettingModel;
use App\Models\UserModel;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\LedgerService;

final class AuthController extends BaseController
{
    public function showLogin(): void
    {
        if (!AuthService::hasAnyUser()) {
            redirect('/setup');
        }
        $this->render('auth/login', ['pageTitle' => 'Entrar no CredX'], 'auth');
    }

    public function login(): void
    {
        if (!AuthService::hasAnyUser()) {
            redirect('/setup');
        }

        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            flash('danger', 'Informe seu e-mail e sua senha.');
            set_old_input(['email' => $email]);
            redirect('/login');
        }

        $result = AuthService::attemptLogin($email, $password);
        if (!$result['success']) {
            flash('danger', $result['error'] ?? 'Falha na autenticação.');
            set_old_input(['email' => $email]);
            redirect('/login');
        }

        redirect('/dashboard');
    }

    public function logout(): void
    {
        AuthService::logout('Logout solicitado pelo usuário');
        AuthService::startSession();
        flash('success', 'Você saiu do sistema com segurança.');
        redirect('/login');
    }

    public function showSetup(): void
    {
        if (AuthService::hasAnyUser()) {
            redirect('/login');
        }
        $this->render('auth/setup', ['pageTitle' => 'Configuração Inicial — CredX'], 'auth');
    }

    public function storeSetup(): void
    {
        if (AuthService::hasAnyUser()) {
            flash('warning', 'O sistema já foi configurado.');
            redirect('/login');
        }

        // Sem a chave, qualquer visitante poderia criar o administrador antes do dono
        $setupKey = (string) security_config('setup_key', '');
        if (app_config('env') !== 'local' && (strlen($setupKey) < 16 || !hash_equals($setupKey, trim((string) ($_POST['setup_key'] ?? ''))))) {
            app_log('warning', 'Tentativa de instalação com chave ausente ou incorreta', ['ip' => client_ip()]);
            flash('danger', strlen($setupKey) < 16 ? 'Defina security.setup_key (mínimo 16 caracteres) no arquivo de configuração.' : 'Chave de instalação incorreta.');
            redirect('/setup');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirmation'] ?? '');
        $companyName = trim((string) ($_POST['company_name'] ?? 'CredX Gestão Financeira'));
        $initialCapitalCents = cents_from_input($_POST['initial_capital'] ?? '0');

        set_old_input($_POST);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Informe um nome e um e-mail válidos.');
            redirect('/setup');
        }

        if (mb_strlen($password, 'UTF-8') < 12) {
            flash('danger', 'A senha deve possuir pelo menos 12 caracteres.');
            redirect('/setup');
        }

        if ($password !== $confirm) {
            flash('danger', 'A confirmação de senha não confere.');
            redirect('/setup');
        }

        if ($initialCapitalCents < 0) {
            flash('danger', 'O capital inicial não pode ser negativo.');
            redirect('/setup');
        }

        $userId = Database::transaction(static function () use ($name, $email, $password, $companyName, $initialCapitalCents): int {
            $id = UserModel::create($name, $email, $password, 'admin');
            SettingModel::set('company_name', $companyName !== '' ? $companyName : 'CredX Gestão Financeira', $id);

            if ($initialCapitalCents > 0) {
                LedgerService::record(
                    category: 'initial_capital',
                    direction: 'in',
                    amountCents: $initialCapitalCents,
                    originLabel: 'Sócio / Administrador',
                    destinationLabel: 'Caixa CredX',
                    description: 'Capital inicial informado na configuração do sistema',
                    justification: 'Abertura inicial de caixa',
                    userId: $id
                );
            }

            AuditService::log('setup_completed', 'user', $id, "Administrador inicial criado: {$email}", null, ['email' => $email, 'initial_capital_cents' => $initialCapitalCents], $id);
            return $id;
        });

        AuthService::attemptLogin($email, $password);
        flash('success', 'CredX configurado com sucesso! Bem-vindo(a), ' . $name . '.');
        redirect('/dashboard');
    }
}
