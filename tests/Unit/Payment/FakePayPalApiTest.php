<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\PayPal\PayPalApi;
use OrillaCart\Tests\Fixtures\Payment\FakePayPalApi;
use OrillaCart\Tests\Fixtures\Payment\PayPalApiContract;

/** The tests' PayPal, to the same contract as the site's client asking a stand-in of PayPal's API (WordPressPayPalApiTest). */
final class FakePayPalApiTest extends PayPalApiContract
{
    private FakePayPalApi $payPal;

    protected function setUp(): void
    {
        $this->payPal = new FakePayPalApi();
    }

    protected function api(): PayPalApi
    {
        return $this->payPal;
    }

    protected function approve(string $orderId): void
    {
        $this->payPal->orderStatus[$orderId] = 'APPROVED';
    }

    protected function refuseRefunds(string $issue): void
    {
        $this->payPal->refuses = $issue;
    }

    protected function goDown(): void
    {
        $this->payPal->reachable = false;
    }

    protected function signWebhooks(bool $signed): void
    {
        $this->payPal->signed = $signed;
    }
}
