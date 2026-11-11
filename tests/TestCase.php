<?php

namespace Tests;

use App\Models\Currency;
use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Setting::$cache and Currency::$activeMemo are static per process;
        // sub-requests in other tests must not leak values into this test.
        Setting::flushCache();
        Currency::clearCache();
    }

    protected function tearDown(): void
    {
        Setting::flushCache();
        Currency::clearCache();

        parent::tearDown();
    }
}
