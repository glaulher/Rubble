<?php

namespace App\Api\Services;

use App\Api\Helpers\MailerFactory;
use App\Api\Repositories\PvRepository;
use App\Config\Env;

class PvEmailService
{
    public function send(array $pv, array $items, string $subjectKey, ?string $uf = null, ?string $local = null): array
    {
        $uf = $uf ?? $pv['uf'] ?? '';
        $envKey = $uf === 'ES' ? 'PV_EMAILS_ES' : 'PV_EMAILS_RJ';

        $displayLocation = $local ?: $pv['local'];
        $displayAddress = !empty($pv['local_do_endereco']) ? $pv['local_do_endereco'] : ($local ?: $pv['local']);

        $osNumbers = array_map(fn(array $r) => $r['os'], $pv['tickets'] ?? []);
        $osStr = implode(', ', $osNumbers);

        $subjects = $this->buildSubjectTemplates("PV: {$pv['numero_pv']}", $displayLocation, $displayAddress, $osStr);

        if (!isset($subjects[$subjectKey])) {
            return ['success' => false, 'message' => 'Assunto inválido'];
        }
        if (empty($osNumbers)) {
            return ['success' => false, 'message' => 'PV não possui número de OS'];
        }

        $pdfPaths = self::resolvePdfPaths($osNumbers);
        if (is_string($pdfPaths)) {
            return ['success' => false, 'message' => $pdfPaths];
        }
        $reportPaths = self::resolveReportPaths($items);
        if (is_string($reportPaths)) {
            return ['success' => false, 'message' => $reportPaths];
        }
        $orcamentoPaths = self::resolveOrcamentoPaths($items);

        $body = $this->buildBody($pv, $items, $subjectKey, false, $uf);
        return self::configureMailer($pdfPaths, $reportPaths, $orcamentoPaths, $subjects[$subjectKey], $body, $envKey);
    }

    public function buildBatchSubject(array $pvs, string $subjectKey, ?string $local = null): ?string
    {
        if (empty($pvs)) {
            return null;
        }

        $firstPv = $pvs[0];
        $displayLocation = ($local !== null && $local !== '') ? $local : ($firstPv['local'] ?? '');
        $displayAddress = !empty($firstPv['local_do_endereco'])
            ? $firstPv['local_do_endereco']
            : (($local !== null && $local !== '') ? $local : ($firstPv['local'] ?? ''));

        $osStr = implode(', ', $this->extractBatchOsNumbers($pvs));
        $allPvNums = implode(', ', array_map(fn($p) => $p['numero_pv'] ?? '-', $pvs));

        $subjects = $this->buildSubjectTemplates("PVs: {$allPvNums}", $displayLocation, $displayAddress, $osStr);
        return $subjects[$subjectKey] ?? null;
    }

    private function buildSubjectTemplates(string $prefix, string $displayLocation, string $displayAddress, string $osStr): array
    {
        return [
            'materiais' => "{$prefix} - {$displayLocation} - Aquisição de Materiais - {$displayAddress} - {$osStr}",
            'servicos' => "{$prefix} - {$displayLocation} - Execução de serviços - {$displayAddress} - {$osStr}",
            'contratacao' => "{$prefix} - {$displayLocation} - Contratação de Serviços - {$displayAddress} - {$osStr}",
        ];
    }

    private function extractBatchOsNumbers(array $pvs): array
    {
        $allOsNumbers = [];
        foreach ($pvs as $pv) {
            $osVal = $pv['os'] ?? '';
            if (!is_string($osVal) || $osVal === '') {
                continue;
            }
            $parts = array_map('trim', explode(',', $osVal));
            array_push($allOsNumbers, ...$parts);
        }

        return array_values(array_unique(array_filter($allOsNumbers)));
    }

    public function sendBatch(array $pvs, array $items, string $subjectKey, ?string $uf = null, ?string $local = null): array
    {
        if (empty($pvs)) {
            return ['success' => false, 'message' => 'Nenhuma PV selecionada'];
        }

        $firstPv = $pvs[0];
        $uf = $uf ?? $firstPv['uf'] ?? '';
        $envKey = $uf === 'ES' ? 'PV_EMAILS_ES' : 'PV_EMAILS_RJ';

        $subject = $this->buildBatchSubject($pvs, $subjectKey, $local);
        if ($subject === null) {
            return ['success' => false, 'message' => 'Assunto inválido'];
        }

        $allOsNumbers = $this->extractBatchOsNumbers($pvs);
        if (empty($allOsNumbers)) {
            return ['success' => false, 'message' => 'Nenhuma PV possui número de OS'];
        }

        $pdfPaths = self::resolvePdfPaths($allOsNumbers);
        if (is_string($pdfPaths)) {
            return ['success' => false, 'message' => $pdfPaths];
        }
        $reportPaths = self::resolveReportPaths($items);
        if (is_string($reportPaths)) {
            return ['success' => false, 'message' => $reportPaths];
        }
        $orcamentoPaths = self::resolveOrcamentoPaths($items);

        $body = $this->buildBatchBody($pvs, $subjectKey, $uf);
        return self::configureMailer($pdfPaths, $reportPaths, $orcamentoPaths, $subject, $body, $envKey);
    }

    public function buildBatchBody(array $pvs, string $subjectKey, string $uf = ''): string
    {
        $saudacao = $this->buildGreeting($uf);
        [$intro, $closing] = $this->buildBatchMessages($subjectKey);

        $tablesHtml = '';
        $pvSummaries = [];
        foreach ($pvs as $pv) {
            $pvItems = $pv['itens'] ?? [];
            if (empty($pvItems)) {
                continue;
            }
            $tablesHtml .= $this->buildSinglePvTableHtml($pv, $pvItems);
            $pvSummaries[] = [
                'numero_pv' => (string) ($pv['numero_pv'] ?? '-'),
                'equipment' => $this->formatEquipmentSummary($pv),
                'subtotal' => $this->sumItemsTotal($pvItems),
            ];
        }

        $summaryHtml = count($pvSummaries) > 1 ? $this->buildBatchSummaryHtml($pvSummaries) : '';

        return "
            <div style='font-family:Arial,sans-serif;padding:20px;max-width:800px;'>
                <p>{$saudacao}</p>
                <p>{$intro}</p>
                <p>{$closing}</p>
                {$tablesHtml}
                {$summaryHtml}
                <p style='margin-top:24px;color:#64748b;font-size:12px;'>E-mail automático do sistema Rubble.</p>
            </div>
        ";
    }

    private function buildGreeting(string $uf): string
    {
        $responsavelEnvKey = $uf === 'ES' ? 'RESPONSAVEL_ES' : 'RESPONSAVEL_RJ';
        $responsavel = Env::get($responsavelEnvKey, '');

        return $responsavel !== '' ? "Olá, {$responsavel} e equipe," : 'Olá, pessoal,';
    }

    private function buildBatchMessages(string $subjectKey): array
    {
        if ($subjectKey === 'servicos') {
            return [
                'Solicitamos, por favor, a aprovação para o faturamento dos itens tabelados abaixo.',
                'Ficamos no aguardo do retorno',
            ];
        }

        return [
            'Solicitamos, por gentileza, a análise dos materiais relacionados na tabela abaixo, necessários para darmos continuidade ao reparo da(s) máquina(s).',
            'Ficamos no aguardo do retorno para seguimento das tratativas.',
        ];
    }

    private function sumItemsTotal(array $items): float
    {
        return array_sum(array_map(fn($i) => (float) ($i['valor_total'] ?? 0), $items));
    }

    private function formatLpuLabel(string $lpuOrigin): string
    {
        if ($lpuOrigin === '') {
            return 'FLPU';
        }

        $label = str_replace('lpu_', '', $lpuOrigin);
        $label = str_replace('_', ' ', $label);

        return ucwords($label);
    }

    private function formatEquipmentSummary(array $pv): string
    {
        $equipamento = trim((string) ($pv['equipamento'] ?? ''));
        if ($equipamento === '') {
            return '';
        }

        if (!empty($pv['capacidade'])) {
            return $equipamento . ' - ' . number_format((float) $pv['capacidade'], 0, ',', '.') . ' TR';
        }

        return $equipamento;
    }

    private function buildBatchSummaryHtml(array $pvSummaries): string
    {
        $e = fn(?string $v): string => htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');

        $rowsHtml = '';
        $grandTotal = 0.0;

        foreach ($pvSummaries as $summary) {
            $grandTotal += $summary['subtotal'];
            $pvNum = $e($summary['numero_pv']);
            $equip = $e($summary['equipment'] !== '' ? $summary['equipment'] : '-');
            $formattedSubtotal = number_format($summary['subtotal'], 2, ',', '.');

            $rowsHtml .= "
                <tr>
                    <td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>PV {$pvNum}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$equip}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;font-weight:bold;'>R$ {$formattedSubtotal}</td>
                </tr>
            ";
        }

        $formattedGrandTotal = number_format($grandTotal, 2, ',', '.');

        return "
            <div style='margin-top:24px;border-top:2px solid #cbd5e1;padding-top:16px;'>
                <h3 style='font-size:14px;font-weight:bold;color:#1e293b;margin-bottom:8px;'>Resumo por PV</h3>
                <table cellpadding='0' cellspacing='0' border='0' style='border-collapse:collapse;width:100%;'>
                    <thead>
                        <tr style='background-color:#f1f5f9;'>
                            <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>PV</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Equipamento</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Valor Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {$rowsHtml}
                    </tbody>
                    <tfoot>
                        <tr style='background-color:#f8fafc;'>
                            <td colspan='2' style='padding:10px;border:1px solid #ddd;text-align:right;font-weight:bold;'>Total Geral</td>
                            <td style='padding:10px;border:1px solid #ddd;text-align:right;font-weight:bold;'>R$ {$formattedGrandTotal}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        ";
    }

    private function buildSinglePvTableHtml(array $pv, array $items): string
    {
        $e = fn(?string $v): string => htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');

        $pvNum = $e($pv['numero_pv'] ?? '-');
        $local = $e($pv['local'] ?? '');
        $equipSummary = $this->formatEquipmentSummary($pv);
        $equipInfo = $equipSummary !== '' ? ' - ' . $e($equipSummary) : '';

        $memorialHtml = $this->buildMemorialHtml($items, 'margin-top:16px;margin-bottom:12px;');
        $proposalTableHtml = $this->buildProposalTableHtml($items, "Total PV {$pvNum}", false);

        return "
            <div style='margin-top:24px;border-top:2px solid #cbd5e1;padding-top:16px;'>
                <h2 style='font-size:15px;font-weight:bold;color:#1e293b;margin-bottom:2px;'>PV {$pvNum}{$equipInfo}</h2>
                <p style='font-size:12px;color:#64748b;margin-bottom:12px;'>{$local}</p>
                {$memorialHtml}
                {$proposalTableHtml}
            </div>
        ";
    }

    private function buildProposalTableHtml(array $items, string $footerLabel, bool $showPvColumn = false): string
    {
        $e = fn(?string $v): string => htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');

        $hasLaudo = false;
        $hasFlpu = false;
        foreach ($items as $item) {
            if (!empty($item['laudo']) && $item['laudo'] !== 'N/A') {
                $hasLaudo = true;
            }
            if (($item['fatura'] ?? '') === 'flpu') {
                $hasFlpu = true;
            }
        }

        $pvTh = $showPvColumn ? "<th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>PV</th>" : '';
        $flpuTh = $hasFlpu
            ? "<th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Valor s/ BDI</th><th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>BDI (%)</th>"
            : '';
        $reportTh = $hasLaudo ? "<th style='padding:10px;border:1px solid #ddd;text-align:center;font-size:12px;'>Laudo</th>" : '';

        $rowsHtml = '';
        foreach ($items as $item) {
            $lpuLabel = $this->formatLpuLabel((string) ($item['lpu_origem'] ?? ''));
            $itemNumber = $e((string) ($item['numero_item'] ?? '-'));
            $lpuDescription = $e($item['descricao_lpu'] ?? '-');
            $description = $e($item['descricao'] ?? '-');
            $value = isset($item['valor']) ? number_format((float) $item['valor'], 2, ',', '.') : '-';
            $flpuSource = $item['valor_flpu'] ?? $item['valor'] ?? null;
            $flpuValue = $flpuSource !== null ? number_format((float) $flpuSource, 2, ',', '.') : '-';
            $qty = $e((string) ($item['quantidade'] ?? '-'));
            $bdi = isset($item['bdi']) ? $item['bdi'] . '%' : '-';
            $totalValue = isset($item['valor_total']) ? number_format((float) $item['valor_total'], 2, ',', '.') : '-';
            $reportItem = $e($item['laudo'] ?? '');

            $pvCell = $showPvColumn ? "<td style='padding:8px;border:1px solid #ddd;'>{$e($item['numero_pv'] ?? '-')}</td>" : '';
            $flpuCell1 = $hasFlpu ? "<td style='padding:8px;border:1px solid #ddd;text-align:right;'>R$ {$flpuValue}</td>" : '';
            $flpuCell2 = $hasFlpu ? "<td style='padding:8px;border:1px solid #ddd;text-align:right;'>{$bdi}</td>" : '';
            $reportCell = $hasLaudo ? "<td style='padding:8px;border:1px solid #ddd;text-align:center;'>{$reportItem}</td>" : '';

            $rowsHtml .= "
                <tr>
                    {$pvCell}
                    <td style='padding:8px;border:1px solid #ddd;'>{$lpuLabel}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$itemNumber}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$lpuDescription}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$description}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>R$ {$value}</td>
                    {$flpuCell1}
                    {$flpuCell2}
                    {$reportCell}
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>{$qty}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>R$ {$totalValue}</td>
                </tr>
            ";
        }

        $formattedTotal = number_format($this->sumItemsTotal($items), 2, ',', '.');
        $colspan = 6 + ($hasFlpu ? 2 : 0) + ($hasLaudo ? 1 : 0) + ($showPvColumn ? 1 : 0);

        return "
            <table cellpadding='0' cellspacing='0' border='0' style='border-collapse:collapse;width:100%;'>
                <thead>
                    <tr style='background-color:#f1f5f9;'>
                        {$pvTh}
                        <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>LPU Origem</th>
                        <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Nº</th>
                        <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Descrição LPU</th>
                        <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Especificação</th>
                        <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Valor LPU</th>
                        {$flpuTh}
                        {$reportTh}
                        <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Qtd</th>
                        <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Valor Total</th>
                    </tr>
                </thead>
                <tbody>
                    {$rowsHtml}
                </tbody>
                <tfoot>
                    <tr style='background-color:#f8fafc;'>
                        <td colspan='{$colspan}' style='padding:10px;border:1px solid #ddd;text-align:right;font-weight:bold;'>{$footerLabel}</td>
                        <td style='padding:10px;border:1px solid #ddd;text-align:right;font-weight:bold;'>R$ {$formattedTotal}</td>
                    </tr>
                </tfoot>
            </table>
        ";
    }

    private function buildMemorialHtml(array $items, string $wrapperStyle): string
    {
        $e = fn(?string $v): string => htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');

        $memorialRows = '';
        foreach ($items as $item) {
            if (empty($item['filtro_data'])) {
                continue;
            }
            $fd = json_decode($item['filtro_data'], true);
            if (!$fd) {
                continue;
            }
            $itemNum = $e($item['numero_item'] ?? '-');
            $desc = $e($item['descricao'] ?? '-');
            $tamanho = $e($fd['tamanho'] ?? '-');
            $pecas = $e((string) ($fd['qtd_pecas'] ?? 0));
            $areaPlaca = isset($fd['area_placa']) ? number_format((float) $fd['area_placa'], 4, ',', '.') : '-';
            $areaTotal = isset($fd['area_plana_total']) ? number_format((float) $fd['area_plana_total'], 4, ',', '.') : '-';
            $qtdCobrar = $e((string) ($fd['qtd_cobrar'] ?? 0));
            $memorialRows .= "
                <tr>
                    <td style='padding:8px;border:1px solid #ddd;'>{$itemNum}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$desc}</td>
                    <td style='padding:8px;border:1px solid #ddd;'>{$tamanho}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>{$pecas}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>{$areaPlaca}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;'>{$areaTotal}</td>
                    <td style='padding:8px;border:1px solid #ddd;text-align:right;font-weight:bold;'>{$qtdCobrar}</td>
                </tr>
            ";
        }

        if ($memorialRows === '') {
            return '';
        }

        return "
            <div style='{$wrapperStyle}'>
                <h3 style='font-size:14px;font-weight:bold;color:#334155;margin-bottom:8px;'>Memorial de Cálculo</h3>
                <table cellpadding='0' cellspacing='0' border='0' style='border-collapse:collapse;width:100%;'>
                    <thead>
                        <tr style='background-color:#f1f5f9;'>
                            <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Nº Item</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Descrição</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:left;font-size:12px;'>Tamanho</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Peças</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Área placa (m²)</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Área total (m²)</th>
                            <th style='padding:10px;border:1px solid #ddd;text-align:right;font-size:12px;'>Qtd cobrar</th>
                        </tr>
                    </thead>
                    <tbody>
                        {$memorialRows}
                    </tbody>
                </table>
            </div>
        ";
    }

    public static function buildPlainText(string $html): string
    {
        $text = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = preg_replace('~</(p|div|li|tr|h[1-6])>~i', "\n", $text);
        $text = preg_replace('~<(td|th)[^>]*>~i', ' ', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n\s*\n+/', "\n", $text);

        return trim($text);
    }

    private static function resolvePdfPaths(array $osNumbers): array|string
    {
        $pdfPaths = [];
        $osDir = PvRepository::OS_DIR;
        foreach ($osNumbers as $osNum) {
            $osNum = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($osNum));
            if ($osNum === '') continue;
            $path = $osDir . '/' . basename($osNum) . '.pdf';
            if (!file_exists($path)) {
                return "PDF da OS {$osNum} não encontrado. Coloque o arquivo em OS/{$osNum}.pdf e tente novamente.";
            }
            $pdfPaths[] = $path;
        }
        if (empty($pdfPaths)) {
            return 'Nenhuma OS válida para anexar';
        }
        return $pdfPaths;
    }

    private static function resolveReportPaths(array $items): array|string
    {
        $reportPaths = [];
        $reportDir = PvRepository::LAUDO_DIR;
        foreach ($items as $item) {
            $report = $item['laudo'] ?? null;
            if ($report && $report !== 'N/A') {
                $report = preg_replace('/[^a-zA-Z0-9_-]/', '', basename($report));
                $path = $reportDir . '/' . $report . '.pdf';
                if (!file_exists($path)) {
                    return "PDF do laudo {$report} não encontrado. Coloque o arquivo em LAUDO/{$report}.pdf e tente novamente.";
                }
                $reportPaths[] = $path;
            }
        }
        return $reportPaths;
    }

    private static function resolveOrcamentoPaths(array $items): array
    {
        $orcamentoPaths = [];
        $reportDir = PvRepository::LAUDO_DIR;
        foreach ($items as $item) {
            $orcamento = $item['orcamento'] ?? null;
            if ($orcamento) {
                foreach (array_map('trim', explode(',', $orcamento)) as $file) {
                    if ($file === '') continue;
                    $file = preg_replace('/[^a-zA-Z0-9_-]/', '', basename($file));
                    $path = $reportDir . '/' . $file . '.pdf';
                    if (file_exists($path)) {
                        $orcamentoPaths[] = $path;
                    }
                }
            }
        }
        return $orcamentoPaths;
    }

    private static function resolveEmailRecipients(string $envKey): array
    {
        $to = [];
        foreach (explode(',', Env::get($envKey, '')) as $email) {
            $email = trim($email);
            if ($email !== '') $to[] = $email;
        }
        $cc = [];
        foreach (explode(',', Env::get($envKey . '_CC', '')) as $email) {
            $email = trim($email);
            if ($email !== '') $cc[] = $email;
        }
        return ['to' => $to, 'cc' => $cc];
    }

    private static function configureMailer(array $pdfPaths, array $reportPaths, array $orcamentoPaths, string $subject, string $body, string $envKey): array
    {
        $recipients = self::resolveEmailRecipients($envKey);

        try {
            $mail = MailerFactory::create(60);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->AltBody = self::buildPlainText($body);

            $replyTo = Env::get('PV_REPLY_TO', '');
            if ($replyTo !== '') {
                $mail->addReplyTo($replyTo, Env::get('SMTP_FROM_NAME', 'Rubble'));
            }

            foreach ($recipients['to'] as $email) $mail->addAddress($email);
            foreach ($recipients['cc'] as $email) $mail->addCC($email);
            foreach ($pdfPaths as $p) $mail->addAttachment($p);
            foreach ($reportPaths as $p) $mail->addAttachment($p);
            foreach ($orcamentoPaths as $p) $mail->addAttachment($p);

            $mail->send();
            return ['success' => true, 'message' => 'E-mail enviado com sucesso'];
        } catch (\Throwable $e) {
            $logMsg = isset($mail) ? $mail->ErrorInfo : $e->getMessage();
            error_log('Erro ao enviar e-mail PV: ' . $logMsg);
            return ['success' => false, 'message' => 'Erro ao enviar e-mail. Tente novamente mais tarde.'];
        }
    }

    public function buildBody(array $pv, array $items, string $subjectKey = '', bool $isBatch = false, string $uf = ''): string
    {
        $e = fn(?string $v): string => htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8');

        $saudacao = $this->buildGreeting($uf);
        $equipSummary = $this->formatEquipmentSummary($pv);
        $equipmentInfo = $equipSummary !== '' ? ' ' . $e($equipSummary) : '';

        $memorialHtml = $this->buildMemorialHtml($items, 'margin-top:24px;margin-bottom:16px;');
        $proposalTableHtml = $this->buildProposalTableHtml($items, 'Total Geral', $isBatch);

        $locality = $pv['localidade'] ?? '';
        if ($isBatch || ($memorialHtml !== '' && $locality !== '')) {
            [$intro, $closing] = $this->buildBatchMessages($subjectKey);
        } elseif ($subjectKey === 'servicos') {
            $intro = "Solicitamos, por favor, a aprovação para o faturamento dos itens tabelados abaixo. Máquina atendida -{$equipmentInfo}.";
            $closing = 'Ficamos no aguardo do retorno';
        } else {
            $intro = "Solicitamos, por gentileza, a análise dos materiais relacionados na tabela abaixo, necessários para darmos continuidade ao reparo da máquina{$equipmentInfo}.";
            $closing = 'Ficamos no aguardo do retorno para seguimento das tratativas.';
        }

        return "
            <div style='font-family:Arial,sans-serif;padding:20px;max-width:800px;'>
                <p>{$saudacao}</p>
                <p>{$intro}</p>
                <p>{$closing}</p>
                {$memorialHtml}
                <div style='margin-top:24px;'>
                    <h3 style='font-size:14px;font-weight:bold;color:#334155;margin-bottom:8px;'>Proposta</h3>
                    {$proposalTableHtml}
                </div>
                <p style='margin-top:24px;color:#64748b;font-size:12px;'>E-mail automático do sistema Rubble.</p>
            </div>
        ";
    }
}
