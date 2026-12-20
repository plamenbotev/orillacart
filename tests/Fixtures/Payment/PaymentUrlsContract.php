<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\PaymentOutcomes;
use OrillaCart\Payment\Application\PaymentUrls;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * What every maker of the addresses a payment provider is given does, the site's and the tests' alike (PLAN 1160):
 * the return and cancel addresses are the gateway's own, carrying the payment and the day signed as
 * PaymentOutcomes reads them back; the notification address carries the shop's key for the gateway.
 */
abstract class PaymentUrlsContract extends TestCase
{
    abstract protected function urls(Signatures $signatures, ClockInterface $clock): PaymentUrls;

    public function testTheWayBackCarriesThePaymentAndTheDaySigned(): void
    {
        $signatures = new Signatures('contract secret');
        $clock = new MockClock('2026-12-20 10:00:00 UTC');
        $urls = $this->urls($signatures, $clock);
        $signed = PaymentOutcomes::returnQuery($signatures, 'paypal', 42, $clock->now());

        foreach (['return' => $urls->returnUrl('paypal', 42), 'cancel' => $urls->cancelUrl('paypal', 42)] as $action => $url) {
            ReadLink::assertWhole($url);
            self::assertStringContainsString("/payments/paypal/{$action}", rawurldecode($url), 'the gateway\'s own address');
            self::assertSame($signed, array_intersect_key(ReadLink::query($url), $signed), 'signed as PaymentOutcomes reads it');
        }
    }

    public function testTheNotificationAddressCarriesTheShopsKeyForTheGateway(): void
    {
        $signatures = new Signatures('contract secret');
        $url = $this->urls($signatures, new MockClock())->notificationUrl('stripe');

        ReadLink::assertCarries($url, 'key', PaymentOutcomes::notificationKey($signatures, 'stripe'));
        self::assertStringContainsString('/payments/stripe/webhook', rawurldecode($url));
    }
}
