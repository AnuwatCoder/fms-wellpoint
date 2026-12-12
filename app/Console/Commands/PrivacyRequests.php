<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrivacyRequests extends Command
{
    protected $signature = 'wellpoint:privacy-requests {--resolve= : Request ID} {--reference= : External review ticket ID}';

    protected $description = 'List pending account reviews or record the reference of a completed external review';

    public function handle(): int
    {
        $pending = DB::table('account_deletion_requests')->whereNull('resolved_at');
        if ($this->option('resolve') === null) {
            $this->table(['Request', 'Member', 'Submitted UTC'], $pending->orderBy('id')->get(['id', 'user_id', 'created_at'])->map(fn ($row) => (array) $row)->all());

            return self::SUCCESS;
        }
        $reference = (string) $this->option('reference');
        $id = filter_var($this->option('resolve'), FILTER_VALIDATE_INT);
        if (! $id || ! preg_match('/\A[A-Za-z0-9_-]{1,80}\z/D', $reference)) {
            $this->error('Supply a request ID and non-personal ticket reference.');

            return self::FAILURE;
        }
        $updated = $pending->where('id', $id)->update(['resolved_at' => now(), 'reference' => $reference]);
        if (! $updated) {
            $this->error('No pending request found.');
        }

        return $updated ? self::SUCCESS : self::FAILURE;
    }
}
