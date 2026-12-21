<?php

namespace Tests\Feature;

use Tests\TestCase;

/** UPLOAD_CONCURRENCY: default 3, never below 1, no upper limit. */
class UploadConfigTest extends TestCase
{
    private function concurrencyWhenEnvIs(?string $value): int
    {
        $value === null ? putenv('UPLOAD_CONCURRENCY') : putenv("UPLOAD_CONCURRENCY=$value");
        $_ENV['UPLOAD_CONCURRENCY'] = $_SERVER['UPLOAD_CONCURRENCY'] = $value;
        if ($value === null) {
            unset($_ENV['UPLOAD_CONCURRENCY'], $_SERVER['UPLOAD_CONCURRENCY']);
        }
        return (require config_path('upload.php'))['concurrency'];
    }

    protected function tearDown(): void
    {
        $this->concurrencyWhenEnvIs(null);
        parent::tearDown();
    }

    public function test_default_minimum_and_no_maximum(): void
    {
        $this->assertSame(3, $this->concurrencyWhenEnvIs(null));
        $this->assertSame(1, $this->concurrencyWhenEnvIs('0'));
        $this->assertSame(1, $this->concurrencyWhenEnvIs('-4'));
        $this->assertSame(1, $this->concurrencyWhenEnvIs('abc'));
        $this->assertSame(8, $this->concurrencyWhenEnvIs('8'));
        $this->assertSame(500, $this->concurrencyWhenEnvIs('500'));
    }
}
