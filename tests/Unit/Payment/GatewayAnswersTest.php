<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Extension\Payment\FindsRefunds;
use OrillaCart\Extension\Payment\RefundRefused;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Payment\Application\Gateways;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The shop's gateways answer a refund alike (PLAN 1077, 1078): one contract, run on each. A no is RefundRefused; the
 * provider away, or still working on the same id, is ProviderUnavailable, never a no; a refund the provider made
 * is found by the shop's id for it, and one it never made is not.
 */
final class GatewayAnswersTest extends TestCase
{
    private const array SETTINGS = [
        'stripe' => ['secret_key' => 'sk_live_shop', 'webhook_secret' => 'whsec_shop'],
        'paypal' => ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1'],
    ];

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
    }

    /** @return iterable<string, array{string}> */
    public static function gateways(): iterable
    {
        yield 'Stripe' => ['stripe'];
        yield 'PayPal' => ['paypal'];
    }

    #[DataProvider('gateways')]
    public function testANoIsARefusal(string $id): void
    {
        $this->answers($id, 'refuses');

        $this->expectException(RefundRefused::class);
        $this->gateway($id)->refund($this->request($id), $this->settings($id));
    }

    #[DataProvider('gateways')]
    public function testStillWorkingOnTheSameIdIsNotARefusal(string $id): void
    {
        $this->answers($id, 'in flight');

        $this->expectException(ProviderUnavailable::class);
        $this->gateway($id)->refund($this->request($id), $this->settings($id));
    }

    #[DataProvider('gateways')]
    public function testAProviderAwayIsNotARefusal(string $id): void
    {
        $this->answers($id, 'away');

        $this->expectException(ProviderUnavailable::class);
        $this->gateway($id)->refund($this->request($id), $this->settings($id));
    }

    #[DataProvider('gateways')]
    public function testARefundIsFoundByTheShopsIdOnlyWhenTheProviderMadeIt(string $id): void
    {
        $gateway = $this->gateway($id);
        $before = $gateway->findRefund($this->request($id), $this->settings($id));
        self::assertNull($before, 'none made yet');

        $made = $gateway->refund($this->request($id), $this->settings($id));

        $found = $gateway->findRefund($this->request($id), $this->settings($id));
        self::assertNotNull($found);
        self::assertSame([$made->reference, false], [$found->reference, $found->pending]);
        self::assertNull($gateway->findRefund($this->request($id, 'orillacart-refund-8'), $this->settings($id)), 'not another refund\'s');
    }

    private function gateway(string $id): FindsRefunds
    {
        $gateway = new Gateways($this->shop->extensions, new NullLogger())->get($id);
        self::assertInstanceOf(FindsRefunds::class, $gateway);

        return $gateway;
    }

    private function settings(string $id): Settings
    {
        return new Settings(self::SETTINGS[$id]);
    }

    /** The refund of the order's payment, as the shop sends it: Stripe's payment intent, PayPal's order and capture. */
    private function request(string $id, string $refund = 'orillacart-refund-7'): RefundRequest
    {
        return $id === 'stripe'
            ? new RefundRequest($refund, 1001, 'cs_test_1', 'pi_1', '8.00', 'EUR')
            : new RefundRequest($refund, 1001, 'PAYPAL-1', 'CAPTURE-PAYPAL-1', '8.00', 'EUR');
    }

    private function answers(string $id, string $how): void
    {
        $stripe = $this->shop->stripeApi;
        $payPal = $this->shop->payPalApi;
        match ([$id, $how]) {
            ['stripe', 'refuses'] => $stripe->refuses = ['request' => 'POST /v1/refunds', 'code' => 'amount_too_large', 'message' => 'Too large.'],
            ['stripe', 'in flight'] => $stripe->refuses = ['request' => 'POST /v1/refunds', 'code' => 'idempotency_key_in_use', 'message' => 'In use.', 'status' => 409],
            ['stripe', 'away'] => $stripe->reachable = false,
            ['paypal', 'refuses'] => $payPal->refuses = 'REFUND_AMOUNT_EXCEEDED',
            ['paypal', 'in flight'] => [$payPal->refuses, $payPal->refusalStatus] = ['Still being processed.', 409],
            ['paypal', 'away'] => $payPal->reachable = false,
            default => throw new \LogicException("No answer {$how} of {$id}."),
        };
    }
}
