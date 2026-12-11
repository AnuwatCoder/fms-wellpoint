<?php

declare(strict_types=1);

$target = dirname(__DIR__).'/public/icons';

/** @param GdImage $image */
function drawThickLine($image, int $x1, int $y1, int $x2, int $y2, int $thickness, int $color): void
{
    $length = hypot($x2 - $x1, $y2 - $y1);

    if ($length === 0.0) {
        return;
    }

    $offsetX = (int) round(-($y2 - $y1) / $length * $thickness / 2);
    $offsetY = (int) round(($x2 - $x1) / $length * $thickness / 2);
    imagefilledpolygon($image, [
        $x1 + $offsetX, $y1 + $offsetY,
        $x2 + $offsetX, $y2 + $offsetY,
        $x2 - $offsetX, $y2 - $offsetY,
        $x1 - $offsetX, $y1 - $offsetY,
    ], $color);
    imagefilledellipse($image, $x1, $y1, $thickness, $thickness, $color);
    imagefilledellipse($image, $x2, $y2, $thickness, $thickness, $color);
}

if (! is_dir($target)) {
    mkdir($target, 0755, true);
}

foreach ([192, 512] as $size) {
    $image = imagecreatetruecolor($size, $size);
    imageantialias($image, true);

    $brand = imagecolorallocate($image, 15, 118, 110);
    $brandDark = imagecolorallocate($image, 17, 94, 89);
    $white = imagecolorallocate($image, 255, 255, 255);

    imagefill($image, 0, 0, $brandDark);
    imagefilledellipse($image, (int) ($size * 0.78), (int) ($size * 0.18), (int) ($size * 0.65), (int) ($size * 0.65), $brand);

    $heart = [];
    $scale = $size / 45;

    for ($point = 0; $point <= 120; $point++) {
        $angle = ($point / 120) * 2 * M_PI;
        $x = 16 * sin($angle) ** 3;
        $y = (13 * cos($angle)) - (5 * cos(2 * $angle)) - (2 * cos(3 * $angle)) - cos(4 * $angle);
        $heart[] = (int) round(($size * 0.5) + ($x * $scale));
        $heart[] = (int) round(($size * 0.49) - ($y * $scale));
    }

    imagefilledpolygon($image, $heart, $white);

    $line = max(5, (int) ($size * 0.026));
    $ecg = imagecolorallocate($image, 253, 224, 71);
    drawThickLine($image, (int) ($size * 0.22), (int) ($size * 0.52), (int) ($size * 0.38), (int) ($size * 0.52), $line, $ecg);
    drawThickLine($image, (int) ($size * 0.38), (int) ($size * 0.52), (int) ($size * 0.45), (int) ($size * 0.39), $line, $ecg);
    drawThickLine($image, (int) ($size * 0.45), (int) ($size * 0.39), (int) ($size * 0.53), (int) ($size * 0.64), $line, $ecg);
    drawThickLine($image, (int) ($size * 0.53), (int) ($size * 0.64), (int) ($size * 0.61), (int) ($size * 0.52), $line, $ecg);
    drawThickLine($image, (int) ($size * 0.61), (int) ($size * 0.52), (int) ($size * 0.78), (int) ($size * 0.52), $line, $ecg);

    imagepng($image, "{$target}/icon-{$size}.png", 9);
    imagedestroy($image);
}
