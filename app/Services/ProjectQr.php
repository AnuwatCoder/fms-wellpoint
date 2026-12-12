<?php

namespace App\Services;

use App\Models\HealthActivity;
use App\Models\RewardRedemption;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class ProjectQr
{
    public static function activity(HealthActivity $activity): string
    {
        return self::code('activity:'.$activity->slug.':'.$activity->updated_at?->getTimestamp());
    }

    public static function pickup(RewardRedemption $redemption): string
    {
        return self::code('pickup:'.$redemption->redemption_code);
    }

    private static function code(string $context): string
    {
        return strtoupper(substr(hash_hmac('sha256', $context, (string) config('app.key')), 0, 32));
    }

    public static function image(string $code): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(256), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($code));
    }
}
