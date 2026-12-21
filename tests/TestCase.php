<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $target = getenv('WELLPOINT_DRILL_DB');
        $db = $app->make('db')->connection();

        if ($target === false) {
            if (! $app->environment('testing') || $db->getName() !== 'sqlite' || $db->getDatabaseName() !== ':memory:') {
                throw new RuntimeException('Refusing to refresh a database outside the in-memory SQLite test database.');
            }

            return $app;
        }

        if (! $app->environment('testing') || ! preg_match('/^wp_drill_[a-f0-9]{16}_source$/D', $target)
            || $db->getName() !== 'pgsql' || $db->getDatabaseName() !== $target
            || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $db->scalar('SELECT current_database()') !== $target) {
            throw new RuntimeException('Refusing to refresh a database outside the local PostgreSQL drill.');
        }

        return $app;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
