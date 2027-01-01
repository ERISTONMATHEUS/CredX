<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\SimplePdf;
use App\Models\SettingModel;
use PDO;

/**
 * Serviço de Geração, Versionamento e PDF de Contratos (preparado para Assinatura Eletrônica).
 */
final class ContractService
{
    public static function generateForLoan(int $loanId, ?array $customClauses = null, ?int $userId = null): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT l.*, c.full_name, c.cpf, c.rg, c.birth_date, c.phone, c.whatsapp, c.email,
                    c.cep, c.address, c.address_number, c.complement, c.neighborhood, c.city, c.state
             FROM loans l
             INNER JOIN clients c ON c.id = l.client_id
             WHERE l.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $loanId]);
        $loan = $stmt->fetch();
        if (!$loan) {
            throw new \InvalidArgumentException('Empréstimo não encontrado.');
        }

        $instStmt = $pdo->prepare('SELECT * FROM loan_installments WHERE loan_id = :id ORDER BY installment_number ASC');
        $instStmt->execute(['id' => $loanId]);
        $installments = $instStmt->fetchAll();

        $settings = SettingModel::all();
        $clauses = $customClauses;
        if ($clauses === null) {
            $decoded = json_decode((string) ($settings['contract_default_clauses'] ?? '[]'), true);
            $clauses = is_array($decoded) && $decoded !== [] ? $decoded : [
                '1. OBJETO: Concessão de empréstimo pessoal/comercial conforme quadro resumo.',
                '2. PAGAMENTO: Quitação nas datas estipuladas no cronograma.',
                '3. ENCARGOS: Aplicam-se exclusivamente os encargos contratados neste instrumento.',
                '4. FORO: Foro da comarca do credor.',
            ];
        }

        $verStmt = $pdo->prepare('SELECT COALESCE(MAX(version), 0) FROM contracts WHERE loan_id = :id');
        $verStmt->execute(['id' => $loanId]);
        $version = ((int) $verStmt->fetchColumn()) + 1;

        $contractCode = $loan['loan_code'] . ($version > 1 ? '-V' . $version : '');
        $title = 'Instrumento Particular de Confissão de Dívida e Empréstimo — ' . $loan['loan_code'];
        $renderedHtml = self::buildContractHtml($loan, $installments, $clauses, $settings, $contractCode, $version);

        // Gera PDF real em storage/contracts/
        $pdfDir = (string) app_config('paths.contracts', dirname(__DIR__, 2) . '/storage/contracts');
        if (!is_dir($pdfDir)) {
            @mkdir($pdfDir, 0750, true);
        }
        $pdfFilename = $contractCode . '.pdf';
        $pdfBinary = self::buildContractPdf($loan, $installments, $clauses, $settings, $contractCode, $version);
        file_put_contents($pdfDir . '/' . $pdfFilename, $pdfBinary);

        $ins = $pdo->prepare(
            'INSERT INTO contracts (
                contract_code, loan_id, client_id, version, title, clauses_json, rendered_html, pdf_path,
                signature_status, generated_by, generated_at
            ) VALUES (
                :code, :loan_id, :client_id, :version, :title, :clauses, :html, :pdf_path,
                "unsigned", :uid, NOW()
            )'
        );
        $ins->execute([
            'code'      => $contractCode,
            'loan_id'   => $loanId,
            'client_id' => $loan['client_id'],
            'version'   => $version,
            'title'     => $title,
            'clauses'   => json_encode(array_values($clauses), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'html'      => $renderedHtml,
            'pdf_path'  => $pdfFilename,
            'uid'       => $userId ?? current_user_id(),
        ]);
        $contractId = (int) $pdo->lastInsertId();

        AuditService::log(
            'contract_generated',
            'contract',
            $contractId,
            "Contrato {$contractCode} (v{$version}) gerado para {$loan['loan_code']}",
            null,
            ['contract_code' => $contractCode, 'version' => $version],
            $userId
        );

        return $contractId;
    }

    private static function buildContractHtml(
        array $loan,
        array $installments,
        array $clauses,
        array $settings,
        string $contractCode,
        int $version
    ): string {
        $totalAmount = array_sum(array_map(fn($r) => (int) $r['original_amount_cents'], $installments));
        $totalInterest = array_sum(array_map(fn($r) => (int) $r['interest_cents'], $installments));
        $companyName = e($settings['company_name'] ?? 'CredX Gestão Financeira');
        $companyDoc = e($settings['company_document'] ?? '');
        $companyCity = e($settings['company_city'] ?? 'São Paulo/SP');

        $rowsHtml = '';
        foreach ($installments as $inst) {
            $rowsHtml .= sprintf(
                '<tr><td>%d</td><td>%s</td><td>%s</td><td>%s</td><td><strong>%s</strong></td></tr>',
                (int) $inst['installment_number'],
                e(format_date($inst['due_date'])),
                e(money_from_cents((int) $inst['principal_cents'])),
                e(money_from_cents((int) $inst['interest_cents'])),
                e(money_from_cents((int) $inst['original_amount_cents']))
            );
        }

        $clausesHtml = '';
        foreach ($clauses as $clause) {
            $clausesHtml .= '<p class="mb-2">' . nl2br(e((string) $clause)) . '</p>';
        }

        $addrParts = array_filter([
            $loan['address'] ?? '',
            $loan['address_number'] ?? '',
            $loan['complement'] ?? '',
            $loan['neighborhood'] ?? '',
            $loan['city'] ?? '',
            $loan['state'] ?? '',
        ]);
        $fullAddr = $addrParts !== [] ? implode(', ', $addrParts) : 'Não informado';

        return '
        <div class="contract-document">
            <div class="border-bottom pb-3 mb-4 d-flex justify-content-between align-items-start">
                <div>
                    <h4 class="mb-1 text-primary fw-bold">' . $companyName . '</h4>
                    <div class="small text-muted">' . ($companyDoc !== '' ? 'Doc.: ' . $companyDoc . ' | ' : '') . $companyCity . '</div>
                </div>
                <div class="text-end">
                    <span class="badge bg-light text-dark border">' . e($contractCode) . ' (v' . $version . ')</span>
                    <div class="small text-muted mt-1">Emissão: ' . date('d/m/Y H:i') . '</div>
                </div>
            </div>
            <h5 class="text-center fw-bold mb-4">INSTRUMENTO PARTICULAR DE EMPRÉSTIMO E CONFISSÃO DE DÍVIDA</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border">
                        <div class="fw-bold small text-uppercase text-muted mb-1">Credor</div>
                        <div class="fw-semibold">' . $companyName . '</div>
                        <div class="small">' . ($companyDoc !== '' ? 'CPF/CNPJ: ' . $companyDoc : 'Administração Própria') . '</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="p-3 bg-light rounded border">
                        <div class="fw-bold small text-uppercase text-muted mb-1">Devedor</div>
                        <div class="fw-semibold">' . e($loan['full_name']) . '</div>
                        <div class="small">CPF: ' . e(format_cpf($loan['cpf'])) . ' | Tel.: ' . e($loan['phone'] ?: $loan['whatsapp'] ?: '—') . '</div>
                        <div class="small text-muted">' . e($fullAddr) . '</div>
                    </div>
                </div>
            </div>
            <h6 class="fw-bold text-primary">Quadro Resumo da Operação (' . e($loan['loan_code']) . ')</h6>
            <table class="table table-sm table-bordered mb-4">
                <tbody>
                    <tr><th>Valor Principal</th><td>' . e(money_from_cents((int) $loan['approved_amount_cents'])) . '</td><th>Modalidade</th><td>' . e(calculation_mode_label((string) $loan['calculation_mode'])) . '</td></tr>
                    <tr><th>Taxa de Juros</th><td>' . e(format_percent($loan['interest_rate'], 4)) . ' / período</td><th>Periodicidade</th><td>' . e(periodicity_label((string) $loan['periodicity'], $loan['custom_days'] !== null ? (int) $loan['custom_days'] : null)) . '</td></tr>
                    <tr><th>Parcelas</th><td>' . (int) $loan['installments_count'] . 'x</td><th>Total de Juros</th><td>' . e(money_from_cents($totalInterest)) . '</td></tr>
                    <tr><th>Total Contratado</th><td><strong>' . e(money_from_cents($totalAmount)) . '</strong></td><th>Multa / Mora Atraso</th><td>Multa ' . e(format_percent($loan['late_fee_rate'])) . ' | Mora ' . e(format_percent($loan['daily_late_interest_rate'], 4)) . '/dia</td></tr>
                </tbody>
            </table>
            <h6 class="fw-bold text-primary">Cronograma de Parcelas</h6>
            <table class="table table-sm table-striped table-bordered mb-4">
                <thead><tr><th>#</th><th>Vencimento</th><th>Principal</th><th>Juros</th><th>Valor Parcela</th></tr></thead>
                <tbody>' . $rowsHtml . '</tbody>
            </table>
            <h6 class="fw-bold text-primary">Cláusulas Contratuais</h6>
            <div class="mb-4">' . $clausesHtml . '</div>
            <div class="alert alert-light border small text-muted">
                <strong>Status de Assinatura:</strong> Documento gerado sem assinatura eletrônica confirmada. A assinatura física ou integração eletrônica deverá ser confirmada separadamente.
            </div>
            <div class="row mt-5 pt-3 text-center">
                <div class="col-6"><div class="border-top pt-2 mx-3 small">' . $companyName . '<br><span class="text-muted">CREDOR</span></div></div>
                <div class="col-6"><div class="border-top pt-2 mx-3 small">' . e($loan['full_name']) . '<br><span class="text-muted">DEVEDOR (CPF ' . e(format_cpf($loan['cpf'])) . ')</span></div></div>
            </div>
        </div>';
    }

    private static function buildContractPdf(
        array $loan,
        array $installments,
        array $clauses,
        array $settings,
        string $contractCode,
        int $version
    ): string {
        $totalAmount = array_sum(array_map(fn($r) => (int) $r['original_amount_cents'], $installments));
        $totalInterest = array_sum(array_map(fn($r) => (int) $r['interest_cents'], $installments));
        $companyName = (string) ($settings['company_name'] ?? 'CredX Gestão Financeira');
        $companyDoc = (string) ($settings['company_document'] ?? '');
        $companyCity = (string) ($settings['company_city'] ?? 'São Paulo/SP');

        $pdf = new SimplePdf("Contrato {$contractCode}");
        $pdf->addHeaderBanner($companyName . ' — CredX ERP Financeiro', "Contrato {$contractCode} (Versao {$version}) | Operacao {$loan['loan_code']}");
        $pdf->addTitle('INSTRUMENTO PARTICULAR DE EMPRESTIMO E CONFISSAO DE DIVIDA', 12.0);

        $pdf->addSectionHeading('1. QUALIFICACAO DAS PARTES');
        $pdf->addParagraph("CREDOR: {$companyName}" . ($companyDoc !== '' ? " | Documento: {$companyDoc}" : '') . " | Cidade/Foro: {$companyCity}", 9.2);
        $pdf->addParagraph(
            "DEVEDOR: {$loan['full_name']} | CPF: " . format_cpf($loan['cpf']) .
            (!empty($loan['rg']) ? " | RG: {$loan['rg']}" : '') .
            " | Contato: " . ($loan['phone'] ?: $loan['whatsapp'] ?: 'Nao informado'),
            9.2
        );

        $pdf->addSectionHeading('2. QUADRO RESUMO DA OPERACAO');
        $summaryRows = [
            ['Valor Principal Aprovado', money_from_cents((int) $loan['approved_amount_cents']), 'Modalidade', calculation_mode_label((string) $loan['calculation_mode'])],
            ['Taxa de Juros', format_percent($loan['interest_rate'], 4) . ' / periodo', 'Periodicidade', periodicity_label((string) $loan['periodicity'], $loan['custom_days'] !== null ? (int) $loan['custom_days'] : null)],
            ['Quantidade de Parcelas', (string) $loan['installments_count'] . 'x', 'Total de Juros', money_from_cents($totalInterest)],
            ['Valor Total Contratado', money_from_cents($totalAmount), 'Data da Contratacao', format_date($loan['contract_date'])],
            ['Multa / Mora Atraso', format_percent($loan['late_fee_rate']) . ' / ' . format_percent($loan['daily_late_interest_rate'], 4) . ' dia', 'Desconto Quitacao', format_percent($loan['early_payoff_discount_rate'])],
        ];
        $pdf->addTable(['Campo', 'Valor', 'Campo', 'Valor'], $summaryRows, [120, 135, 115, 141], 8.2);

        $pdf->addSectionHeading('3. CRONOGRAMA DE PARCELAS');
        $instRows = [];
        foreach ($installments as $inst) {
            $instRows[] = [
                (string) $inst['installment_number'] . '/' . $loan['installments_count'],
                format_date($inst['due_date']),
                money_from_cents((int) $inst['principal_cents']),
                money_from_cents((int) $inst['interest_cents']),
                money_from_cents((int) $inst['original_amount_cents']),
            ];
        }
        $pdf->addTable(['Parcela', 'Vencimento', 'Principal', 'Juros', 'Total da Parcela'], $instRows, [75, 100, 112, 112, 112], 8.2);

        $pdf->addSectionHeading('4. CLAUSULAS CONTRATUAIS');
        foreach ($clauses as $clause) {
            $pdf->addParagraph((string) $clause, 9.0);
        }

        $pdf->addSpacer(14);
        $pdf->addParagraph("Local e Data: {$companyCity}, " . date('d/m/Y') . '.', 9.2);
        $pdf->addParagraph('Observacao: Documento gerado sem assinatura eletronica validada ate que seja formalmente assinado.', 8.2);
        $pdf->addSpacer(20);
        $pdf->addParagraph('_________________________________________          _________________________________________', 9.0);
        $pdf->addParagraph("CREDOR: {$companyName}                             DEVEDOR: {$loan['full_name']}", 8.5, true);

        return $pdf->output();
    }
}
