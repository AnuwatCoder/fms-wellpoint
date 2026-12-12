<?php

namespace App\Console\Commands;

use App\Services\EvidenceLifecycle;
use Illuminate\Console\Command;

class PruneEvidence extends Command
{
    protected $signature = 'wellpoint:prune-evidence {--days= : Preview a proposed period} {--apply : Apply the configured retention period}';

    protected $description = 'Preview or remove reviewed evidence images under the configured retention policy';

    public function handle(EvidenceLifecycle $service): int
    {
        $apply = (bool) $this->option('apply');
        $days = filter_var($this->option('days') ?? config('wellpoint.evidence.retention_days'), FILTER_VALIDATE_INT);
        if (! $days || $days < 1 || $days > 36500 || ($apply && $this->option('days') !== null)) {
            $this->error('Set FMS_EVIDENCE_RETENTION_DAYS to an approved number of days. --days is preview only.');

            return self::FAILURE;
        }
        $this->info($apply ? 'Applying policy' : 'Preview only');
        foreach ($service->prune($days, $apply) as $name => $count) {
            $this->line("$name = $count");
        }

        return $apply && $service->drain() > 0 ? self::FAILURE : self::SUCCESS;
    }
}
