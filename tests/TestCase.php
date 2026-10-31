<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the real NPI Registry: an HTTP call without a
        // matching Http::fake() throws instead of going out.
        Http::preventStrayRequests();
    }
}
