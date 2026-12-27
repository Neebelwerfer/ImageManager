<?php

namespace Tests\Feature;

use Tests\TestCase;

/** UPLOAD_BUDGET_POINTS: default 6, never below 1, no upper limit. */
class UploadConfigTest extends TestCase
{
    private function budgetWhenEnvIs(?string $value): int
    {
        $value === null ? putenv('UPLOAD_BUDGET_POINTS') : putenv("UPLOAD_BUDGET_POINTS=$value");
        $_ENV['UPLOAD_BUDGET_POINTS'] = $_SERVER['UPLOAD_BUDGET_POINTS'] = $value;
        if ($value === null) {
            unset($_ENV['UPLOAD_BUDGET_POINTS'], $_SERVER['UPLOAD_BUDGET_POINTS']);
        }
        return (require config_path('upload.php'))['budget_points'];
    }

    protected function tearDown(): void
    {
        $this->budgetWhenEnvIs(null);
        parent::tearDown();
    }

    public function test_default_minimum_and_no_maximum(): void
    {
        $this->assertSame(6, $this->budgetWhenEnvIs(null));
        $this->assertSame(1, $this->budgetWhenEnvIs('0'));
        $this->assertSame(1, $this->budgetWhenEnvIs('-4'));
        $this->assertSame(1, $this->budgetWhenEnvIs('abc'));
        $this->assertSame(8, $this->budgetWhenEnvIs('8'));
        $this->assertSame(500, $this->budgetWhenEnvIs('500'));
    }
}
