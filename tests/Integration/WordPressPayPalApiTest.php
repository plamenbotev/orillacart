<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Application\PayPal\PayPalApi;
use OrillaCart\Payment\Infrastructure\PayPal\WordPressPayPalApi;
use OrillaCart\Shared\Security\Secrets;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Payment\FakePayPalServer;
use OrillaCart\Tests\Fixtures\Payment\PayPalApiContract;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use Psr\Log\NullLogger;

/**
 * The site's PayPal client, asking a stand-in of PayPal's API, to the same contract as the tests' PayPal
 * (FakePayPalApiTest); its log left out, as it would print, and its token sealed with a key of the test's own.
 */
final class WordPressPayPalApiTest extends PayPalApiContract
{
    private FakePayPalServer $server;

    protected function setUp(): void
    {
        $this->server = new FakePayPalServer();
        $this->server->install();
    }

    protected function tearDown(): void
    {
        $this->server->uninstall();
        foreach (['contract-secret', FakePayPalServer::WRONG_SECRET] as $secret) {
            // The token the client kept, under the name it gives it.
            delete_transient('orillacart_paypal_' . substr(hash('sha256', 'sandbox:' . self::account($secret)->clientId . ':' . $secret), 0, 32));
        }
    }

    protected function api(): PayPalApi
    {
        return new WordPressPayPalApi(new NullLogger(), new Secrets(new Signatures('contract key')), new CountingRateLimiter());
    }

    protected function approve(string $orderId): void
    {
        $this->server->approve($orderId);
    }

    protected function refuseRefunds(string $issue): void
    {
        $this->server->refuses = $issue;
    }

    protected function goDown(): void
    {
        $this->server->reachable = false;
    }

    protected function signWebhooks(bool $signed): void
    {
        $this->server->signed = $signed;
    }
}
