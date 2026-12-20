<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Stripe\StripeRefused;

/**
 * Stripe's API in memory, behind WordPress's HTTP API (pre_http_request), for the integration tests: nothing goes
 * to Stripe (PLAN 1160). A request is read as Stripe reads it (its form-encoded body or query, its key and its
 * idempotency key) and answered by the tests' Stripe (FakeStripeApi), as Stripe answers over HTTP: the object, or
 * its error with its HTTP status; out of reach, no answer at all. Any other address is left to WordPress.
 */
final class FakeStripeServer
{
    public const string HOST = 'https://api.stripe.com';

    public readonly FakeStripeApi $stripe;
    private ?\Closure $filter = null;

    public function __construct()
    {
        $this->stripe = new FakeStripeApi();
    }

    public function install(): void
    {
        $this->filter = function (mixed $preempt, mixed $arguments, mixed $url): mixed {
            if (!\is_string($url) || !str_starts_with($url, self::HOST . '/') || !\is_array($arguments)) {
                return $preempt;
            }

            return $this->answer($url, $arguments);
        };
        add_filter('pre_http_request', $this->filter, 10, 3);
    }

    public function uninstall(): void
    {
        if ($this->filter !== null) {
            remove_filter('pre_http_request', $this->filter, 10);
            $this->filter = null;
        }
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>|\WP_Error
     */
    private function answer(string $url, array $arguments): array|\WP_Error
    {
        if (!$this->stripe->reachable) {
            return new \WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
        }
        $method = \is_string($arguments['method'] ?? null) ? $arguments['method'] : 'GET';
        $headers = \is_array($arguments['headers'] ?? null) ? $arguments['headers'] : [];
        $path = (string) parse_url($url, \PHP_URL_PATH);
        parse_str($method === 'GET' ? (string) parse_url($url, \PHP_URL_QUERY) : (\is_string($arguments['body'] ?? null) ? $arguments['body'] : ''), $params);
        $key = \is_string($headers['Authorization'] ?? null) ? substr($headers['Authorization'], \strlen('Bearer ')) : '';
        $refused = $this->stripe->refuses;
        if ($refused !== null && $refused['request'] === "{$method} {$path}") {
            return self::reply($refused['status'] ?? 400, ['error' => ['code' => $refused['code'], 'message' => $refused['message']]]);
        }
        $named = [];
        foreach ($params as $name => $value) {
            $named[(string) $name] = $value;
        }
        try {
            return self::reply(200, $this->stripe->request($key, $method, $path, $named, \is_string($headers['Idempotency-Key'] ?? null) ? $headers['Idempotency-Key'] : null));
        } catch (StripeRefused $e) {
            return self::reply($e->status, ['error' => ['code' => $e->stripeCode, 'message' => $e->getMessage()]]);
        }
    }

    /**
     * @param array<mixed> $body
     *
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private static function reply(int $status, array $body): array
    {
        return ['headers' => ['content-type' => 'application/json', 'request-id' => 'req_contract'], 'body' => (string) json_encode($body), 'response' => ['code' => $status, 'message' => ''], 'cookies' => [], 'filename' => null];
    }
}
