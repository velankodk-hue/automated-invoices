<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * RefreshDatabase wraps both connections, so rows written on the logs connection
     * (api_logs) are rolled back after each test as well.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = ['mysql', 'logs'];

    protected function setUp(): void
    {
        parent::setUp();

        // Any HTTP call a test did not fake fails loudly instead of reaching e-conomic.
        Http::preventStrayRequests();
    }
}
