<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\Stripe\StripeApi;
use OrillaCart\Tests\Fixtures\Payment\FakeStripeApi;
use OrillaCart\Tests\Fixtures\Payment\StripeApiContract;

/** The tests' Stripe, to the same contract as the site's client asking a stand-in of Stripe's API (WordPressStripeApiTest). */
final class FakeStripeApiTest extends StripeApiContract
{
    private FakeStripeApi $stripe;

    protected function setUp(): void
    {
        $this->stripe = new FakeStripeApi();
    }

    protected function api(): StripeApi
    {
        return $this->stripe;
    }

    protected function stripe(): FakeStripeApi
    {
        return $this->stripe;
    }
}
