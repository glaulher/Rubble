<?php

require_once __DIR__ . '/../../../config/autoloader.php';

use App\Api\Services\ScmService;
use App\Config\Env;

Env::load(__DIR__ . '/../../../.env');

$dryRun = in_array('--dry-run', $argv ?? [], true);
$service = new ScmService();
$summary = $service->reconcileAllLinkedPvValues($dryRun);

if (PHP_SAPI === 'cli') {
    $modeLabel = $dryRun ? 'DRY-RUN' : 'APPLIED';
    echo sprintf(
        "[%s] scms_checked=%d items_matched=%d items_updated=%d\n",
        $modeLabel,
        $summary['scms_checked'],
        $summary['items_matched'],
        $summary['items_updated']
    );

    foreach ($summary['changes'] as $change) {
        echo sprintf(
            "  SCM %s | PV %s | item #%d | qtd %.2f -> %.2f | total %.2f -> %.2f\n",
            $change['scm'] ?? '',
            $change['numero_pv'] ?? '',
            $change['id'],
            $change['old_quantidade'],
            $change['quantidade'],
            $change['old_valor_total'],
            $change['new_valor_total']
        );
    }

    exit(0);
}

return $summary;
