<?php

namespace App\Support;

use JsonException;
use RuntimeException;

final class Asset
{
    /**
     * Resolve a versioned public URL from the frontend asset manifest.
     */
    public static function url(string $source): string
    {
        $entry = self::manifest()[$source] ?? null;

        if (! is_array($entry) || ! isset($entry['file'], $entry['version'])) {
            throw new RuntimeException("Asset [{$source}] is missing from the build manifest.");
        }

        $file = $entry['file'];
        $version = $entry['version'];

        if (! is_string($file)
            || str_contains($file, '..')
            || preg_match('/\Aassets\/[A-Za-z0-9_.\/-]+\.(?:css|js)\z/', $file) !== 1
            || ! is_string($version)
            || preg_match('/\A[a-f0-9]{12}\z/', $version) !== 1) {
            throw new RuntimeException("Asset [{$source}] has an invalid build manifest entry.");
        }

        if (! is_file(public_path("build/{$file}"))) {
            throw new RuntimeException("Built asset [{$file}] does not exist.");
        }

        return asset("build/{$file}").'?v='.$version;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    private static function manifest(): array
    {
        $manifestPath = public_path('build/manifest.json');

        if (! is_file($manifestPath)) {
            throw new RuntimeException('Frontend assets have not been built. Run npm run build.');
        }

        $contents = file_get_contents($manifestPath);

        if (! is_string($contents)) {
            throw new RuntimeException('The frontend asset manifest could not be read.');
        }

        $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($manifest) || ($manifest['_format'] ?? null) !== 'tailwind-cli-esbuild') {
            throw new RuntimeException('The frontend asset manifest has an unsupported format.');
        }

        return $manifest;
    }
}
