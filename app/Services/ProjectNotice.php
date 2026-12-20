<?php

namespace App\Services;

use App\Jobs\SendWellPointPush;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Str;

final class ProjectNotice
{
    public function send(int $userId, string $topic, string $message): void
    {
        $this->sendTo(User::query()->findOrFail($userId), $topic, $message);
    }

    public function sendTo(User $user, string $topic, string $message): void
    {
        $userId = $user->id;
        $prefs = $user->profile->notification_preferences ?? [];
        if (! ($prefs[$topic] ?? true)) {
            return;
        }

        if ($prefs['in_app'] ?? true) {
            $user->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => $topic, 'data' => ['message' => $message],
            ]);
        }
        if (($prefs['push'] ?? false) && config('wellpoint.vapid.privateKey')) {
            foreach (PushSubscription::query()->where('user_id', $userId)->pluck('id') as $id) {
                SendWellPointPush::dispatch($id, $userId, $topic)->afterCommit();
            }
        }
    }
}
