<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;

final class ProjectSettings
{
    /** @return array{http_timeout:int,http_connect_timeout:int} */
    public static function timeouts(): array
    {
        $value = SystemSetting::query()->where('key', 'authentik.timeouts')->first()?->value;

        return [
            'http_timeout' => (int) ($value['http_timeout'] ?? config('oidc.connections.authentik.http_timeout')),
            'http_connect_timeout' => (int) ($value['http_connect_timeout'] ?? config('oidc.connections.authentik.http_connect_timeout')),
        ];
    }

    /** @return array{name:string,year:int,start:string,end:string,goal:int} */
    public static function current(): array
    {
        $values = SystemSetting::query()->whereIn('key', ['project.name', 'project.year_be', 'project.period', 'steps.default_daily_goal'])->pluck('value', 'key');
        $year = (int) ($values['project.year_be'] ?? 2570);

        return [
            'name' => $values['project.name'] ?? 'FMS WellPoint',
            'year' => $year,
            'start' => $values['project.period']['start'] ?? ($year - 543).'-01-01',
            'end' => $values['project.period']['end'] ?? ($year - 543).'-12-31',
            'goal' => (int) ($values['steps.default_daily_goal'] ?? 7000),
        ];
    }

    /** @param int|string|array<string, mixed> $value */
    public static function save(User $actor, string $key, int|string|array $value): void
    {
        $setting = SystemSetting::query()->updateOrCreate(['key' => $key], [
            'group' => explode('.', $key)[0], 'value' => $value, 'is_public' => ! str_starts_with($key, 'authentik.'),
        ]);
        ProjectAudit::record($actor, $setting, 'setting.updated', ['key' => $key, 'value' => $value]);
    }
}
