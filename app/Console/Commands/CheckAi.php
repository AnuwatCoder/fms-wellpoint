<?php

namespace App\Console\Commands;

use App\Services\Ai\AiService;
use App\Services\Ai\AiUsage;
use App\Services\Ai\SmartOcr;
use Illuminate\Console\Command;
use Throwable;

final class CheckAi extends Command
{
    protected $signature = 'wellpoint:ai-check {--live : Send one uncached diagnostic request using the configured AI account}
        {--ocr : With --live, verify step and date extraction from a synthetic image}';

    protected $description = 'Inspect AI configuration and current quota without displaying credentials or prompts';

    public function handle(AiService $ai, AiUsage $usage, SmartOcr $ocr): int
    {
        $state = $ai->configuration();
        $result = $this->option('live') ? ($this->option('ocr') ? $ocr->probe() : $ai->probe()) : null;
        $ok = $state === 'ready' && (! $this->option('ocr') || $ocr->enabled()) && ($result?->successful() ?? true);
        try {
            $summary = $usage->summary();
        } catch (Throwable) {
            $summary = null;
            $ok = false;
        }
        $this->line(json_encode([
            'ok' => $ok, 'configuration' => $state, 'live' => $result?->status,
            'http_status' => $result?->httpStatus, 'reported_tokens' => $result?->tokens,
            'today' => $summary, 'daily_requests' => config('ai.daily_requests'), 'daily_tokens' => config('ai.daily_tokens'),
        ], JSON_THROW_ON_ERROR));

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
