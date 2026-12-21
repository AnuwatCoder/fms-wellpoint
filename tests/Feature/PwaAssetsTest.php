<?php

namespace Tests\Feature;

use App\Support\Asset;
use Tests\TestCase;

class PwaAssetsTest extends TestCase
{
    public function test_anuphan_is_served_locally_and_available_offline(): void
    {
        $stylesheet = '/fonts/anuphan/anuphan.css';
        $this->get('/')->assertOk()->assertSee($stylesheet);
        $this->assertStringContainsString($stylesheet, file_get_contents(public_path('offline.html')));
        $css = file_get_contents(public_path($stylesheet));
        $this->assertStringNotContainsString('https://', $css);
        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString($stylesheet, $worker);
        foreach (['thai', 'latin', 'latin-ext', 'vietnamese'] as $subset) {
            $file = "/fonts/anuphan/{$subset}.woff2";
            $this->assertStringContainsString("./{$subset}.woff2", $css);
            $this->assertSame('wOF2', file_get_contents(public_path($file), false, null, 0, 4));
            if (in_array($subset, ['thai', 'latin'], true)) {
                $this->assertStringContainsString($file, $worker);
            }
        }
    }

    public function test_manifest_and_required_install_icons_are_present(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
    }

    public function test_application_loads_versioned_assets_from_the_neutral_build_manifest(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('tailwind-cli-esbuild', $manifest['_format']);

        $response = $this->get('/')->assertOk();

        foreach (['resources/css/app.css', 'resources/js/app.js'] as $source) {
            $entry = $manifest[$source];

            $this->assertFileExists(public_path('build/'.$entry['file']));
            $response->assertSee(Asset::url($source), false);
        }
    }

    public function test_service_worker_does_not_cache_navigations_or_private_evidence_routes(): void
    {
        $serviceWorker = file_get_contents(public_path('sw.js'));
        $this->assertIsString($serviceWorker);

        $this->assertStringContainsString("request.mode === 'navigate'", $serviceWorker);
        $this->assertStringNotContainsString("'/dashboard'", $serviceWorker);
        $this->assertStringNotContainsString("'/steps/evidence'", $serviceWorker);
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
