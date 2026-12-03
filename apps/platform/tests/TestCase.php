<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test isolation for cache-backed state. RefreshDatabase resets the
        // database per test, but the rate limiters (auth-token,
        // owner-setup-*, school-signup) keep their windows in the cache
        // store across tests, so one test's credential traffic could answer
        // a later test's requests with 429. Every test therefore starts
        // with an empty cache, exactly as it starts with an empty database.
        // Limiter semantics themselves are asserted inside single tests
        // (see AuthenticationBoundaryTest's rate-limit test), and multi-phase
        // journeys reset their own window at phase boundaries.
        Cache::clear();
    }
}
