<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** The hourly check of payments reaches every one in turn (PLAN 1081). */
final class HourlyCheckTest extends TestCase
{
    /**
     * F35: fifty payments whose gateway was switched off cannot be asked about; each taken goes behind the rest, so
     * a newer payment is asked about on the next run, not never.
     */
    public function testPaymentsThatCannotBeAskedAboutDoNotStarveTheOthers(): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('8', 'virtual'));
        $shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
        // Of an order whose gateway was switched off since: older than the payment below.
        $shop->transactions->run(static function () use ($shop): void {
            for ($i = 0; $i < 50; ++$i) {
                $stuck = new Payment(999, 'gone', Money::of('8'), 'EUR', $shop->clock->now()->modify('-1 hour'));
                $stuck->refer("GONE-{$i}");
                $shop->paymentRecords->save($stuck);
            }
        });
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        $placed = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'paypal'));
        // The customer approved at PayPal and closed the window; no webhook came.
        $shop->payPalApi->orderStatus['PAYPAL-1'] = 'APPROVED';
        $shop->clock->modify('+16 minutes');

        self::assertSame(0, $shop->outcomes->reconcile(), 'the fifty first');
        self::assertSame(1, $shop->outcomes->reconcile(), 'then the newer one');
        self::assertSame('processing', $shop->orders->order($placed->number)->status);
    }
}
