<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class ProjectAudit
{
    /** @param array<string, mixed> $details */
    public static function record(User $actor, Model $subject, string $event, array $details = []): void
    {
        AuditLog::query()->create([
            'user_id' => $actor->id, 'auditable_type' => $subject->getMorphClass(), 'auditable_id' => $subject->getKey(),
            'event' => $event, 'new_values' => $details, 'ip_address' => request()->ip(), 'request_id' => request()->attributes->get('wellpoint_request_id') ?? Str::uuid(),
        ]);
    }
}
