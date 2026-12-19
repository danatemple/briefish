<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * One browser: it keeps the cookies its responses set, and each request starts with no
 * logged-in user or session in memory, so the session is read back from the database
 * as it would be in production. Two Browsers in one test are two separate sessions.
 */
final class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly TestCase $test) {}

    /** @param array<string, string> $headers */
    public function get(string $uri, array $headers = []): TestResponse
    {
        return $this->send('get', $uri, [], $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    public function post(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->send('post', $uri, $data, $headers);
    }

    /** @param array<string, mixed> $data */
    public function put(string $uri, array $data = []): TestResponse
    {
        return $this->send('put', $uri, $data, []);
    }

    public function sessionId(): ?string
    {
        return $this->cookies[config()->string('session.cookie')] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function send(string $method, string $uri, array $data, array $headers): TestResponse
    {
        app('auth')->forgetGuards();
        app()->forgetScopedInstances();
        app()->forgetInstance('auth.driver');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        app()->forgetInstance('redirect');

        // Relative paths are on the apex, wherever the previous request went.
        $url = str_starts_with($uri, '/') ? rtrim(config()->string('app.url'), '/').$uri : $uri;
        $response = $this->test->asBrowser($this->cookies, $headers)->{$method}($url, $data);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $value = $response->getCookie($cookie->getName(), decrypt: true)?->getValue();
                if (is_string($value)) {
                    $this->cookies[$cookie->getName()] = $value;
                }
            }
        }

        return $response;
    }
}
