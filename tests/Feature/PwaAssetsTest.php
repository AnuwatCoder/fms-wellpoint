<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaAssetsTest extends TestCase
{
    public function test_manifest_and_required_install_icons_are_present(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
    }

    public function test_service_worker_does_not_cache_navigations_or_private_evidence_routes(): void
    {
        $serviceWorker = file_get_contents(public_path('sw.js'));
        $this->assertIsString($serviceWorker);

        $this->assertStringContainsString("request.mode === 'navigate'", $serviceWorker);
        $this->assertStringNotContainsString("'/dashboard'", $serviceWorker);
        $this->assertStringNotContainsString("'/steps/evidence'", $serviceWorker);
        $this->assertStringNotContainsString("'/steps/walking'", $serviceWorker);
        $this->assertStringContainsString('private|no-store', $serviceWorker);
    }

    public function test_local_ocr_worker_core_variants_and_languages_are_deployable(): void
    {
        foreach ([
            'vendor/tesseract/worker.min.js',
            'vendor/tesseract/core/tesseract-core-lstm.wasm.js',
            'vendor/tesseract/core/tesseract-core-simd-lstm.wasm.js',
            'vendor/tesseract/core/tesseract-core-relaxedsimd-lstm.wasm.js',
            'vendor/tesseract/lang/eng.traineddata.gz',
            'vendor/tesseract/lang/tha.traineddata.gz',
        ] as $asset) {
            $this->assertFileExists(public_path($asset));
        }
    }
}
