<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Application\Stripe\StripeApi;
use OrillaCart\Payment\Infrastructure\Stripe\WordPressStripeApi;
use OrillaCart\Tests\Fixtures\Payment\FakeStripeApi;
use OrillaCart\Tests\Fixtures\Payment\FakeStripeServer;
use OrillaCart\Tests\Fixtures\Payment\StripeApiContract;
use Psr\Log\NullLogger;

/** The site's Stripe client (its log left out: it would print), asking a stand-in of Stripe's API, to the same contract as the tests' Stripe (FakeStripeApiTest). */
final class WordPressStripeApiTest extends StripeApiContract
{
    private FakeStripeServer $server;

    protected function setUp(): void
    {
        $this->server = new FakeStripeServer();
        $this->server->install();
    }

    protected function tearDown(): void
    {
        $this->server->uninstall();
    }

    protected function api(): StripeApi
    {
        return new WordPressStripeApi(new NullLogger());
    }

    protected function stripe(): FakeStripeApi
    {
        return $this->server->stripe;
    }
}
