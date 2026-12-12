<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Models\UserProfile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

class SendWellPointPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $subscriptionId, public int $userId, public string $topic) {}

    public function handle(WebPush $push): void
    {
        $device = PushSubscription::query()->where('user_id', $this->userId)->find($this->subscriptionId);
        $prefs = UserProfile::query()->where('user_id', $this->userId)->first()->notification_preferences ?? [];
        if (! $device || ! ($prefs['push'] ?? false) || ! ($prefs[$this->topic] ?? true) || ! self::supported($device->endpoint)) {
            return;
        }

        $report = $push->sendOneNotification(
            new Subscription($device->endpoint, $device->public_key, $device->auth_token, 'aes128gcm'),
            json_encode(['topic' => $this->topic], JSON_THROW_ON_ERROR)
        );
        if ($report->isSubscriptionExpired()) {
            $device->delete();
        } elseif ($report->isSuccess()) {
            $device->update(['last_used_at' => now()]);
        } else {
            throw new RuntimeException('Push delivery failed.');
        }
    }

    public static function supported(string $url): bool
    {
        return (bool) preg_match('~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)?push\.apple\.com|(?:[a-z0-9-]+\.)?notify\.windows\.com)/[^\s#]+\z~D', $url);
    }
}
