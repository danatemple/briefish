<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestDatabases;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TestDatabases::setUp();
        $this->withoutVite();
    }

    /**
     * Sends the next request with exactly these cookies and headers, as a fresh request
     * from one browser would. See Tests\Support\Browser.
     *
     * @param  array<string, string>  $cookies
     * @param  array<string, string>  $headers
     */
    public function asBrowser(array $cookies, array $headers): static
    {
        $this->defaultCookies = $cookies;
        $this->unencryptedCookies = [];
        $this->defaultHeaders = $headers;

        return $this;
    }
}
