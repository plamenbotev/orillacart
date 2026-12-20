<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

/**
 * PayPal's REST API in memory, behind WordPress's HTTP API (pre_http_request), for the integration tests: nothing
 * goes to PayPal (PLAN 1160). It answers what the shop asks of it as PayPal's v2 API answers: a token for the right
 * keys; an order awaiting the buyer, with its approval link; a capture once the buyer approved, once per request id;
 * refunds of a capture, once per request id, or refused with PayPal's issue; how orders, captures and refunds stand;
 * whether a webhook was signed. Out of reach, no answer at all. Any other address is left to WordPress.
 */
final class FakePayPalServer
{
    public const string HOST = 'https://api-m.sandbox.paypal.com';
    /** The secret PayPal refuses. */
    public const string WRONG_SECRET = 'wrong';

    public bool $reachable = true;
    public bool $signed = true;
    /** PayPal's issue for the refunds it refuses next (REFUND_TIME_LIMIT_EXCEEDED); null: it takes them. */
    public ?string $refuses = null;
    /** @var array<string, array{status: string, amount: string, currency: string, request: string, capture: ?string}> by id */
    private array $orders = [];
    /** @var array<string, array{order: string, amount: string, currency: string, request: string}> by id */
    private array $captures = [];
    /** @var array<string, array{capture: string, amount: string, currency: string, request: string}> by id */
    private array $refunds = [];
    private ?\Closure $filter = null;

    public function install(): void
    {
        $this->filter = function (mixed $preempt, mixed $arguments, mixed $url): mixed {
            if (!\is_string($url) || !str_starts_with($url, self::HOST . '/') || !\is_array($arguments)) {
                return $preempt;
            }
            if (!$this->reachable) {
                return new \WP_Error('http_request_failed', 'cURL error 7: Failed to connect');
            }
            $headers = \is_array($arguments['headers'] ?? null) ? $arguments['headers'] : [];
            $body = \is_string($arguments['body'] ?? null) ? json_decode($arguments['body'], true) : ($arguments['body'] ?? null);

            return $this->answer(\is_string($arguments['method'] ?? null) ? $arguments['method'] : 'GET', (string) parse_url($url, \PHP_URL_PATH), $headers, \is_array($body) ? $body : []);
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

    /** The buyer approves the order at PayPal. */
    public function approve(string $orderId): void
    {
        $order = $this->orders[$orderId] ?? throw new \LogicException("No order {$orderId} to approve.");
        $this->orders[$orderId] = ['status' => 'APPROVED'] + $order;
    }

    /**
     * @param array<mixed> $headers
     * @param array<mixed> $body
     *
     * @return array<string, mixed>
     */
    private function answer(string $method, string $path, array $headers, array $body): array
    {
        $request = \is_string($headers['PayPal-Request-Id'] ?? null) ? $headers['PayPal-Request-Id'] : '';
        if ($method === 'POST' && $path === '/v1/oauth2/token') {
            $basic = base64_decode(substr(\is_string($headers['Authorization'] ?? null) ? $headers['Authorization'] : '', \strlen('Basic ')), true);

            return \is_string($basic) && !str_ends_with($basic, ':' . self::WRONG_SECRET) ? self::reply(200, ['access_token' => 'A21AAcontract', 'token_type' => 'Bearer', 'expires_in' => 32400]) : self::reply(401, ['error' => 'invalid_client', 'error_description' => 'Client Authentication failed']);
        }
        if ($method === 'POST' && $path === '/v2/checkout/orders') {
            return self::reply(200, $this->order($this->create($request, $body)));
        }
        if (preg_match('#^/v2/checkout/orders/([^/]+)(/capture)?$#', $path, $found) === 1) {
            $id = rawurldecode($found[1]);
            if (!isset($this->orders[$id])) {
                return self::issue(404, 'RESOURCE_NOT_FOUND', 'INVALID_RESOURCE_ID');
            }

            return ($found[2] ?? '') === '/capture' ? $this->capture($id, $request) : self::reply(200, $this->order($id));
        }
        if ($method === 'GET' && preg_match('#^/v2/payments/captures/([^/]+)$#', $path, $found) === 1) {
            $capture = $this->captures[rawurldecode($found[1])] ?? null;

            return $capture === null ? self::issue(404, 'RESOURCE_NOT_FOUND', 'INVALID_RESOURCE_ID') : self::reply(200, $this->captureOf(rawurldecode($found[1])));
        }
        if ($method === 'POST' && preg_match('#^/v2/payments/captures/([^/]+)/refund$#', $path, $found) === 1) {
            return $this->refund(rawurldecode($found[1]), $request, $body);
        }
        if ($method === 'GET' && preg_match('#^/v2/payments/refunds/([^/]+)$#', $path, $found) === 1) {
            $id = rawurldecode($found[1]);
            $refund = $this->refunds[$id] ?? null;

            return $refund === null ? self::issue(404, 'RESOURCE_NOT_FOUND', 'INVALID_RESOURCE_ID') : self::reply(200, [
                'id' => $id, 'status' => 'COMPLETED', 'amount' => ['value' => $refund['amount'], 'currency_code' => $refund['currency']], 'custom_id' => $refund['request'],
                'links' => [['rel' => 'up', 'href' => self::HOST . '/v2/payments/captures/' . $refund['capture'], 'method' => 'GET']],
            ]);
        }
        if ($method === 'POST' && $path === '/v1/notifications/verify-webhook-signature') {
            return self::reply(200, ['verification_status' => $this->signed ? 'SUCCESS' : 'FAILURE']);
        }

        return self::issue(400, 'INVALID_REQUEST', "the stand-in was not taught {$method} {$path}");
    }

    /**
     * @param array<mixed> $body
     */
    private function create(string $request, array $body): string
    {
        foreach ($this->orders as $id => $order) {
            if ($request !== '' && $order['request'] === $request) {
                return $id;
            }
        }
        $units = \is_array($body['purchase_units'] ?? null) ? $body['purchase_units'] : [];
        $amount = \is_array($units[0] ?? null) && \is_array($units[0]['amount'] ?? null) ? $units[0]['amount'] : [];
        $id = 'ORDER' . (\count($this->orders) + 1) . 'CONTRACT';
        $this->orders[$id] = ['status' => 'PAYER_ACTION_REQUIRED', 'amount' => self::text($amount, 'value'), 'currency' => self::text($amount, 'currency_code'), 'request' => $request, 'capture' => null];

        return $id;
    }

    /** @return array<string, mixed> */
    private function capture(string $orderId, string $request): array
    {
        $order = $this->orders[$orderId];
        if ($order['capture'] !== null) {
            return $this->captures[$order['capture']]['request'] === $request ? self::reply(201, $this->order($orderId)) : self::issue(422, 'UNPROCESSABLE_ENTITY', 'ORDER_ALREADY_CAPTURED');
        }
        if ($order['status'] !== 'APPROVED') {
            return self::issue(422, 'UNPROCESSABLE_ENTITY', 'ORDER_NOT_APPROVED');
        }
        $id = 'CAPTURE' . (\count($this->captures) + 1) . 'CONTRACT';
        $this->captures[$id] = ['order' => $orderId, 'amount' => $order['amount'], 'currency' => $order['currency'], 'request' => $request];
        $this->orders[$orderId] = ['status' => 'COMPLETED', 'capture' => $id] + $order;

        return self::reply(201, $this->order($orderId));
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<string, mixed>
     */
    private function refund(string $captureId, string $request, array $body): array
    {
        if (!isset($this->captures[$captureId])) {
            return self::issue(404, 'RESOURCE_NOT_FOUND', 'INVALID_RESOURCE_ID');
        }
        if ($this->refuses !== null) {
            return self::issue(422, 'UNPROCESSABLE_ENTITY', $this->refuses);
        }
        foreach ($this->refunds as $id => $refund) {
            if ($refund['request'] === $request) {
                return self::reply(201, ['id' => $id, 'status' => 'COMPLETED']);
            }
        }
        $amount = \is_array($body['amount'] ?? null) ? $body['amount'] : [];
        $id = 'REFUND' . (\count($this->refunds) + 1) . 'CONTRACT';
        $this->refunds[$id] = ['capture' => $captureId, 'amount' => self::text($amount, 'value'), 'currency' => self::text($amount, 'currency_code'), 'request' => $request];

        return self::reply(201, ['id' => $id, 'status' => 'COMPLETED']);
    }

    /** @return array<string, mixed> the order as PayPal tells of it */
    private function order(string $id): array
    {
        $order = $this->orders[$id];
        $refunds = array_keys(array_filter($this->refunds, static fn(array $refund): bool => $refund['capture'] === $order['capture']));
        $payments = $order['capture'] === null ? null : ['captures' => [$this->captureOf($order['capture'])], 'refunds' => array_map(static fn(string $refund): array => ['id' => $refund, 'status' => 'COMPLETED'], $refunds)];

        return [
            'id' => $id,
            'status' => $order['status'],
            'purchase_units' => [array_filter(['amount' => ['currency_code' => $order['currency'], 'value' => $order['amount']], 'payments' => $payments], static fn(?array $part): bool => $part !== null)],
            'links' => [['rel' => 'payer-action', 'href' => "https://www.sandbox.paypal.com/checkoutnow?token={$id}", 'method' => 'GET']],
        ];
    }

    /** @return array<string, mixed> */
    private function captureOf(string $id): array
    {
        $capture = $this->captures[$id];

        return ['id' => $id, 'status' => 'COMPLETED', 'amount' => ['currency_code' => $capture['currency'], 'value' => $capture['amount']], 'supplementary_data' => ['related_ids' => ['order_id' => $capture['order']]]];
    }

    /**
     * @param array<mixed> $data
     */
    private static function text(array $data, string $key): string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : '';
    }

    /** @return array<string, mixed> */
    private static function issue(int $status, string $name, string $issue): array
    {
        return self::reply($status, ['name' => $name, 'message' => 'The requested action could not be performed.', 'debug_id' => 'contract', 'details' => [['issue' => $issue]]]);
    }

    /**
     * @param array<mixed> $body
     *
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private static function reply(int $status, array $body): array
    {
        return ['headers' => ['content-type' => 'application/json'], 'body' => (string) json_encode($body, \JSON_UNESCAPED_SLASHES), 'response' => ['code' => $status, 'message' => ''], 'cookies' => [], 'filename' => null];
    }
}
