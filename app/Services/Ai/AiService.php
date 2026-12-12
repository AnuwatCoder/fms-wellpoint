<?php

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

final class AiService
{
    private const PROBE = 'Reply only with OK.';

    private const IMAGE_TOKEN_RESERVE = 2048;

    public function __construct(private AiUsage $usage) {}

    public function configuration(): string
    {
        if (config('ai.enabled') !== true) {
            return 'disabled';
        }
        $endpoint = (string) config('ai.endpoint');
        if (! filter_var($endpoint, FILTER_VALIDATE_URL) || parse_url($endpoint, PHP_URL_SCHEME) !== 'https'
            || parse_url($endpoint, PHP_URL_USER) !== null || parse_url($endpoint, PHP_URL_FRAGMENT) !== null
            || blank(config('ai.api_key')) || blank(config('ai.model'))
            || config('ai.timeout') < 1 || config('ai.timeout') > 120
            || config('ai.cache_seconds') < 0 || config('ai.max_input_bytes') < 1
            || config('ai.max_output_tokens') < 1 || config('ai.daily_requests') < 0 || config('ai.daily_tokens') < 0) {
            return 'unconfigured';
        }

        return 'ready';
    }

    public function probe(?User $actor = null): AiResult
    {
        // Diagnostics always reach the provider and never expose the generated text.
        $result = $this->execute('connection_test', self::PROBE, $actor?->id, true);

        return new AiResult($result->status, httpStatus: $result->httpStatus, tokens: $result->tokens);
    }

    public function probeBudget(): int
    {
        return $this->reservation(self::PROBE, min(32, (int) config('ai.max_output_tokens')));
    }

    private function reservation(#[SensitiveParameter] string $prompt, int $output): int
    {
        // Allow for input bytes, message overhead and the full output allowance.
        return strlen($prompt) + 64 + $output;
    }

    /**
     * Only call from trusted application code with a fixed feature name and minimized input.
     *
     * @param  (callable(string):bool)|null  $accept  Validate feature-specific output before recording success or caching.
     */
    public function complete(string $feature, #[SensitiveParameter] string $prompt, User $actor, ?callable $accept = null): AiResult
    {
        if (! $actor->exists || $feature === 'connection_test' || ! preg_match('/\A[a-z][a-z0-9_]{0,47}\z/D', $feature)) {
            return new AiResult('invalid_input');
        }

        return $this->execute($feature, $prompt, $actor->id, false, $accept);
    }

    /** @param callable(string):bool $accept */
    public function readImage(#[SensitiveParameter] string $prompt, #[SensitiveParameter] string $jpeg, ?User $actor, callable $accept): AiResult
    {
        if (config('ai.ocr_enabled') !== true) {
            return new AiResult('disabled');
        }
        if (($actor !== null && ! $actor->exists) || $jpeg === '' || strlen($jpeg) > 2 * 1024 * 1024) {
            return new AiResult('invalid_input');
        }

        return $this->execute($actor ? 'smart_ocr' : 'smart_ocr_test', $prompt, $actor?->id, false, $accept, $jpeg);
    }

    /** @param (callable(string):bool)|null $accept */
    private function execute(string $feature, #[SensitiveParameter] string $prompt, ?int $userId, bool $probe, ?callable $accept = null, #[SensitiveParameter] ?string $jpeg = null): AiResult
    {
        $state = $this->configuration();
        if ($state !== 'ready') {
            return new AiResult($state);
        }
        if (blank($prompt) || ! mb_check_encoding($prompt, 'UTF-8') || strlen($prompt) > config('ai.max_input_bytes')) {
            return new AiResult('invalid_input');
        }

        $output = (int) config('ai.max_output_tokens');
        if ($probe) {
            $output = min($output, 32);
        }
        // Screenshots and extracted values never enter the shared text cache.
        $ttl = $probe || $jpeg !== null ? 0 : (int) config('ai.cache_seconds');
        try {
            $key = 'wellpoint:ai:'.hash_hmac('sha256', json_encode([
                $feature, $userId, config('ai.endpoint'), config('ai.model'), $output, $prompt,
            ], JSON_THROW_ON_ERROR), (string) config('app.key'));
            if ($ttl > 0 && $userId !== null) {
                $text = $this->fromCache($key);
                if ($text !== null && ($accept === null || $accept($text))) {
                    $this->usage->cached($feature, $userId);

                    return new AiResult('cached', $text);
                }
            }
            $budget = $this->reservation($prompt, $output) + ($jpeg !== null ? self::IMAGE_TOKEN_RESERVE : 0);
            $id = $this->usage->reserve($this->usage->today(), $feature, $userId, $budget);
            if ($id === null) {
                return new AiResult('limit_reached');
            }
            $start = hrtime(true);
            $result = $this->request($prompt, $output, $jpeg);
            if ($result->text !== null && $accept !== null && ! $accept($result->text)) {
                $result = new AiResult('invalid_response', httpStatus: $result->httpStatus, tokens: $result->tokens);
            }
            $this->usage->finish($id, $result, (int) ((hrtime(true) - $start) / 1_000_000));
        } catch (Throwable) {
            Log::warning('wellpoint.ai.unavailable');

            return new AiResult('unavailable');
        }

        if ($ttl > 0 && $result->text !== null) {
            try {
                Cache::put($key, Crypt::encryptString($result->text), $ttl);
            } catch (Throwable) {
                Log::warning('wellpoint.ai.cache_write_failed');
            }
        }

        return $result;
    }

    private function fromCache(string $key): ?string
    {
        try {
            $cached = Cache::get($key);

            return is_string($cached) ? Crypt::decryptString($cached) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function request(#[SensitiveParameter] string $prompt, int $output, #[SensitiveParameter] ?string $jpeg): AiResult
    {
        try {
            $timeout = (int) config('ai.timeout');
            $content = $jpeg === null ? $prompt : [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,'.base64_encode($jpeg)]],
            ];
            $model = $jpeg !== null && filled(config('ai.ocr_model')) ? config('ai.ocr_model') : config('ai.model');
            $response = Http::acceptJson()->asJson()->withToken((string) config('ai.api_key'))
                ->withoutRedirecting()->connectTimeout(min(5, $timeout))->timeout($timeout)
                ->post((string) config('ai.endpoint'), [
                    'model' => $model,
                    'messages' => [['role' => 'user', 'content' => $content]],
                    'max_tokens' => $output,
                    'stream' => false,
                ]);
            if (! $response->successful()) {
                return new AiResult('http_error', httpStatus: $response->status());
            }

            $tokens = $response->json('usage.total_tokens');
            $tokens = is_int($tokens) && $tokens > 0 && $tokens <= 2147483647 ? $tokens : null;
            $text = $response->json('choices.0.message.content');
            if (! is_string($text) || blank($text) || $response->json('choices.0.finish_reason') === 'length') {
                return new AiResult('invalid_response', httpStatus: $response->status(), tokens: $tokens);
            }

            return new AiResult('success', trim($text), $response->status(), $tokens);
        } catch (ConnectionException) {
            return new AiResult('connection_error');
        } catch (Throwable) {
            return new AiResult('unavailable');
        }
    }
}
