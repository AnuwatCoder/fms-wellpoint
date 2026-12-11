<?php

namespace App\Services;

use GdImage;

class PerceptualImageHasher
{
    public function distance(string $first, string $second): ?int
    {
        if (strlen($first) !== 16 || strlen($second) !== 16 || ! ctype_xdigit($first.$second)) {
            return null;
        }

        $distance = 0;

        for ($index = 0; $index < 16; $index++) {
            $xor = hexdec($first[$index]) ^ hexdec($second[$index]);
            $distance += substr_count(decbin($xor), '1');
        }

        return $distance;
    }

    public function hash(string $path): ?string
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        $source = @imagecreatefromstring($contents);

        if (! $source instanceof GdImage) {
            return null;
        }

        $sample = imagecreatetruecolor(9, 8);

        if (! $sample instanceof GdImage) {
            imagedestroy($source);

            return null;
        }

        imagecopyresampled(
            $sample,
            $source,
            0,
            0,
            0,
            0,
            9,
            8,
            imagesx($source),
            imagesy($source),
        );

        $bits = '';

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $left = imagecolorat($sample, $x, $y);
                $right = imagecolorat($sample, $x + 1, $y);

                if ($left === false || $right === false) {
                    imagedestroy($sample);
                    imagedestroy($source);

                    return null;
                }

                $bits .= $this->luminance($left)
                    > $this->luminance($right)
                    ? '1'
                    : '0';
            }
        }

        imagedestroy($sample);
        imagedestroy($source);

        return collect(str_split($bits, 4))
            ->map($this->nibbleToHex(...))
            ->implode('');
    }

    private function nibbleToHex(string $nibble): string
    {
        return match ($nibble) {
            '0000' => '0', '0001' => '1', '0010' => '2', '0011' => '3',
            '0100' => '4', '0101' => '5', '0110' => '6', '0111' => '7',
            '1000' => '8', '1001' => '9', '1010' => 'a', '1011' => 'b',
            '1100' => 'c', '1101' => 'd', '1110' => 'e', '1111' => 'f',
            default => throw new \LogicException('Invalid perceptual hash nibble.'),
        };
    }

    private function luminance(int $color): float
    {
        $red = ($color >> 16) & 0xFF;
        $green = ($color >> 8) & 0xFF;
        $blue = $color & 0xFF;

        return (0.299 * $red) + (0.587 * $green) + (0.114 * $blue);
    }
}
