<?php

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

use App\Modules\Enrichment\Application\EnrichmentOrchestrator;
use App\Modules\Enrichment\Domain\Models\EnrichmentJob;
use Illuminate\Contracts\Console\Kernel;

$jobs = EnrichmentJob::where('status', 'queued')->get();
$processed = 0;
foreach ($jobs as $job) {
    try {
        app(EnrichmentOrchestrator::class)->process($job->id);
        $processed++;
        echo "Job #{$job->id} OK\n";
    } catch (Exception $e) {
        echo "Job #{$job->id} FAIL: {$e->getMessage()}\n";
    }
}
echo "Total processed: {$processed}\n";
