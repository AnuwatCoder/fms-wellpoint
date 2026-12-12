<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class WalkingFeature
{
    public const SETTING_KEY = 'steps.walking_enabled';

    public function isEnabled(): bool
    {
        $setting = SystemSetting::query()
            ->where('key', self::SETTING_KEY)
            ->first(['value']);

        return $this->settingIsEnabled($setting);
    }

    public function setEnabled(User $actor, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $enabled): void {
            $setting = SystemSetting::query()
                ->where('key', self::SETTING_KEY)
                ->lockForUpdate()
                ->first();
            $previousEnabled = $this->settingIsEnabled($setting);

            $setting ??= new SystemSetting(['key' => self::SETTING_KEY]);
            $setting->fill([
                'group' => 'steps',
                'value' => $enabled,
                'description' => 'เปิดให้สมาชิกใช้งานระบบนับก้าวสด',
                'is_public' => true,
            ])->save();

            if ($previousEnabled !== $enabled) {
                ProjectAudit::record($actor, $setting, 'walking_feature.updated', [
                    'previous_enabled' => $previousEnabled,
                    'enabled' => $enabled,
                ]);
            }
        }, 3);
    }

    private function settingIsEnabled(?SystemSetting $setting): bool
    {
        if ($setting === null) {
            return true;
        }

        return filter_var($setting->getAttribute('value'), FILTER_VALIDATE_BOOL);
    }
}
