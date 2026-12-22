<?php

require_once __DIR__ . '/../../../config/autoloader.php';

use App\Api\Services\CivilLpuSyncService;
use App\Config\Env;

Env::load(__DIR__ . '/../../../.env');

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$options = getopt('', ['csv:', 'export-mapping::', 'mapping::', 'apply']);
$csvPath = isset($options['csv']) ? (string) $options['csv'] : '';

if ($csvPath === '') {
    fwrite(STDERR, "Uso: php app/api/Cron/sync_civil_lpu.php --csv=<caminho> [--export-mapping=<saida.csv>] [--mapping=<revisado.csv>] [--apply]\n");
    exit(1);
}

$service = new CivilLpuSyncService();
$newRows = $service->parseCsvFile($csvPath);
$oldRows = $service->getCurrentItems();
$result = $service->buildMapping($oldRows, $newRows);

$stats = ['EXACT' => 0, 'PREFIX' => 0, 'NEW_ONLY' => 0, 'AMBIGUOUS' => 0];
$oldByNew = [];

foreach ($result['mappings'] as $row) {
    $type = $row['match_type'];
    if (isset($stats[$type])) {
        $stats[$type]++;
    }
    if (!empty($row['ambiguous'])) {
        $stats['AMBIGUOUS']++;
    }
    if ($row['numero_item_antigo'] !== null) {
        $oldByNew[(int) $row['numero_item_novo']] = (int) $row['numero_item_antigo'];
    }
}

echo sprintf(
    "CSV=%d | DB_ATUAL=%d | EXACT=%d | PREFIX=%d | NEW_ONLY=%d | AMBIGUOUS=%d | REMOVED_OLD=%d\n",
    count($newRows),
    count($oldRows),
    $stats['EXACT'],
    $stats['PREFIX'],
    $stats['NEW_ONLY'],
    $stats['AMBIGUOUS'],
    count($result['removed_old'])
);

if (!empty($options['export-mapping'])) {
    $exportPath = (string) $options['export-mapping'];
    $service->exportMappingCsv($result['mappings'], $exportPath);
    echo "Mapeamento exportado para: {$exportPath}\n";
}

if (isset($options['apply'])) {
    if (!empty($options['mapping'])) {
        $oldByNew = $service->loadMappingCsv((string) $options['mapping']);
    }
    $summary = $service->applySync($newRows, $oldByNew);
    echo sprintf("[APPLIED] upserted=%d deleted=%d\n", $summary['upserted'], $summary['deleted']);
} else {
    echo "[DRY-RUN] Nenhuma alteracao aplicada ao banco. Use --apply para gravar.\n";
}
