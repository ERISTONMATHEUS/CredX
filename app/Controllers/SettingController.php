<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\SettingModel;
use App\Services\AuditService;
use App\Services\BackupService;

final class SettingController extends BaseController
{
    public function index(): void
    {
        $settings = SettingModel::all();
        $clauses = json_decode((string) ($settings['contract_default_clauses'] ?? '[]'), true);

        $this->render('settings/index', [
            'pageTitle'   => 'Configurações — CredX',
            'settings'    => $settings,
            'clausesText' => is_array($clauses) ? implode("\n", $clauses) : '',
        ]);
    }

    public function backup(): void
    {
        $file = BackupService::create();
        AuditService::log('backup_downloaded', 'settings', 'global', 'Backup do banco de dados baixado');
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="credx-backup-' . date('Y-m-d_Hi') . '.sql.gz"');
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: no-store');
        readfile($file);
        @unlink($file);
        exit;
    }

    public function update(): void
    {
        $keys = [
            'company_name',
            'company_document',
            'company_city',
            'company_address',
            'company_phone',
            'default_late_fee_rate',
            'default_daily_mora_rate',
            'default_early_payoff_discount_rate',
            'default_allocation_order',
            'whatsapp_integration_enabled',
            'esignature_provider',
        ];

        foreach ($keys as $key) {
            if (isset($_POST[$key])) {
                SettingModel::set($key, trim((string) $_POST[$key]));
            }
        }

        if (isset($_POST['contract_default_clauses_text'])) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $_POST['contract_default_clauses_text']) ?: [])));
            SettingModel::set('contract_default_clauses', json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        AuditService::log('settings_updated', 'settings', 'global', 'Configurações gerais e financeiras atualizadas');
        flash('success', 'Configurações salvas com sucesso.');
        redirect('/settings');
    }
}
