<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\AuditService;

final class UserController extends BaseController
{
    public function index(): void
    {
        $this->render('users/index', [
            'pageTitle' => 'Usuários e Permissões — CredX',
            'users'     => UserModel::all(),
            'roles'     => security_config('roles', []),
        ]);
    }

    public function store(): void
    {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'operator');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password, 'UTF-8') < 12) {
            flash('danger', 'Informe nome, e-mail válido e senha com ao menos 12 caracteres.');
            redirect('/users');
        }

        if (!array_key_exists($role, security_config('roles', []))) {
            flash('danger', 'Perfil de acesso inválido.');
            redirect('/users');
        }

        if (UserModel::findByEmail($email) !== null) {
            flash('danger', 'Já existe um usuário cadastrado com este e-mail.');
            redirect('/users');
        }

        $id = UserModel::create($name, $email, $password, $role);
        AuditService::log('user_created', 'user', $id, "Usuário {$email} criado com perfil {$role}");
        flash('success', 'Usuário criado com sucesso.');
        redirect('/users');
    }

    public function update(string $id): void
    {
        $userId = (int) $id;
        $user = UserModel::find($userId);
        if (!$user) {
            flash('danger', 'Usuário não encontrado.');
            redirect('/users');
        }

        $name = trim((string) ($_POST['name'] ?? $user['name']));
        $role = (string) ($_POST['role'] ?? $user['role']);
        $status = (string) ($_POST['status'] ?? $user['status']);
        $newPassword = (string) ($_POST['new_password'] ?? '');

        if ($userId === current_user_id() && $status !== 'active') {
            flash('danger', 'Você não pode desativar sua própria conta ativa.');
            redirect('/users');
        }

        UserModel::updateStatusAndRole($userId, $name, $role, $status);
        if ($newPassword !== '') {
            if (mb_strlen($newPassword, 'UTF-8') < 12) {
                flash('danger', 'A nova senha deve possuir ao menos 12 caracteres.');
                redirect('/users');
            }
            UserModel::updatePassword($userId, $newPassword);
        }

        AuditService::log('user_updated', 'user', $userId, "Usuário {$user['email']} atualizado ({$role}/{$status})");
        flash('success', 'Usuário atualizado com sucesso.');
        redirect('/users');
    }
}
