<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The Vite build is not part of the test environment; views only need the helper not to throw.
        $this->withoutVite();
    }
}
