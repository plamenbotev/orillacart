<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Stripe\StripeApi;
use OrillaCart\Payment\Application\Stripe\StripeRefused;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use PHPUnit\Framework\TestCase;

/**
 * What asking Stripe answers, the site's client against a stand-in of Stripe's API (FakeStripeServer, never the live
 * one) and the tests' Stripe alike (PLAN 1160): a session opens with its lines, nested as Stripe's form encoding
 * nests them, and is read back by its id; a refund asked again under its idempotency key is the same refund; a no
 * to the request itself is StripeRefused with Stripe's code and status (404 for what does not exist); Stripe busy,
 * failing or out of reach is PaymentProviderUnavailable, to ask again later.
 */
abstract class StripeApiContract extends TestCase
{
    protected const string KEY = 'sk_test_contract';

    abstract protected function api(): StripeApi;

    /** The Stripe that answers: the tests' own, behind the stand-in server on the site's side. */
    abstract protected function stripe(): FakeStripeApi;

    public function testASessionOpensWithItsLinesAndIsReadBackByItsId(): void
    {
        $api = $this->api();
        $opened = $api->request(self::KEY, 'POST', '/v1/checkout/sessions', [
            'mode' => 'payment',
            'line_items' => [['quantity' => 2, 'price_data' => ['currency' => 'eur', 'unit_amount' => 1250, 'product_data' => ['name' => 'Lamp & shade = 1+1']]]],
            'metadata' => ['payment' => '42'],
        ], 'open-42');

        self::assertIsString($opened['id'] ?? null);
        self::assertStringStartsWith('cs_', $opened['id']);
        self::assertEquals([2500, 'eur', 'open'], [$opened['amount_total'] ?? null, $opened['currency'] ?? null, $opened['status'] ?? null]);
        self::assertSame($opened['id'], $api->request(self::KEY, 'GET', '/v1/checkout/sessions/' . $opened['id'], ['expand' => ['payment_intent']])['id'] ?? null);
    }

    public function testARefundAskedAgainUnderItsKeyIsTheSameRefund(): void
    {
        $api = $this->api();
        $refund = ['amount' => 500, 'payment_intent' => 'pi_contract', 'metadata' => ['refund' => '7']];
        $first = $api->request(self::KEY, 'POST', '/v1/refunds', $refund, 'refund-7');
        $again = $api->request(self::KEY, 'POST', '/v1/refunds', $refund, 'refund-7');

        self::assertSame($first['id'] ?? null, $again['id'] ?? null);
        self::assertEquals(500, $first['amount'] ?? null);
        $listed = $api->request(self::KEY, 'GET', '/v1/refunds', ['payment_intent' => 'pi_contract'])['data'] ?? null;
        self::assertIsArray($listed);
        self::assertCount(1, $listed);
    }

    public function testWhatDoesNotExistIsRefusedWithStripesCodeAndStatus(): void
    {
        try {
            $this->api()->request(self::KEY, 'GET', '/v1/checkout/sessions/cs_test_none');
            self::fail('refused');
        } catch (StripeRefused $e) {
            self::assertSame(['resource_missing', 404], [$e->stripeCode, $e->status]);
        }
    }

    public function testANoToTheRequestItselfIsRefused(): void
    {
        $this->stripe()->refuses = ['request' => 'POST /v1/refunds', 'code' => 'charge_already_refunded', 'message' => 'Charge ch_1 has already been refunded.'];

        try {
            $this->api()->request(self::KEY, 'POST', '/v1/refunds', ['amount' => 500, 'payment_intent' => 'pi_contract', 'metadata' => []]);
            self::fail('refused');
        } catch (StripeRefused $e) {
            self::assertSame(['charge_already_refunded', 400, 'Charge ch_1 has already been refunded.'], [$e->stripeCode, $e->status, $e->getMessage()]);
        }
    }

    public function testStripeBusyOrFailingIsUnavailableNotARefusal(): void
    {
        foreach ([429 => 'rate_limit', 500 => 'api_error', 401 => ''] as $status => $code) {
            $this->stripe()->refuses = ['request' => 'GET /v1/account', 'code' => $code, 'message' => 'Not now.', 'status' => $status];
            try {
                $this->api()->request(self::KEY, 'GET', '/v1/account');
                self::fail("{$status} is unavailable");
            } catch (PaymentProviderUnavailable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testStripeOutOfReachIsUnavailable(): void
    {
        $this->stripe()->reachable = false;

        $this->expectException(PaymentProviderUnavailable::class);
        $this->api()->request(self::KEY, 'GET', '/v1/account');
    }
}
