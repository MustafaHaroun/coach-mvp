<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Behave like the coach app: Sanctum only starts a session for
        // requests coming from a configured stateful domain.
        config(['sanctum.stateful' => ['localhost:4200']]);
        $this->withHeader('Referer', 'http://localhost:4200/');
    }
}
