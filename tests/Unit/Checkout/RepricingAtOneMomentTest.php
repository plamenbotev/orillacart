<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 1129: an order edited is priced twice, before its transaction to ask the couriers and the tax service, and
 * in it from their answers. Both price it at one moment: an edit at midnight, as a coupon's last day ends, is not
 * answered "try again" because the second pricing saw another day.
 */
final class RepricingAtOneMomentTest extends TestCase
{
    public function testAnEditAsTheCouponsLastDayEndsPricesBothTimesAtTheSameMoment(): void
    {
        // 23:59:58 in Sofia; the coupon ends with the day.
        $shop = new TestShop('2026-10-17 20:59:58 UTC');
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('30', weight: '2'));
        $rate = $shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Bulgaria', '5', regions: ['BG'])]))->rates[0]->id;
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $shop->coupons->create(new SaveCoupon('LASTDAY', 'percent', '10', endsAt: '2026-10-17T23:59:59+03:00'));
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $shop->checkoutCodes->applyCoupon($owner, new CouponCode('LASTDAY'));
        $order = $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: 'rate:' . $rate, payment: 'bank_transfer'));
        self::assertSame(['LASTDAY'], array_map(static fn($discount): string => $discount->code, $shop->orders->order($order->number)->discounts));

        // Each pricing takes a moment: the first ends at midnight.
        $shop->extensions->orderAdjusters[] = new readonly class ($shop->clock) implements OrderAdjuster {
            public function __construct(private MockClock $clock) {}

            public function id(): string
            {
                return 'slow';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                $this->clock->sleep(2);

                return [];
            }
        };

        $edited = $shop->editing->edit($order->number, new EditOrderItems([new EditedItem(10, 2)], 'rate:' . $rate), 7);

        self::assertSame(['LASTDAY'], array_map(static fn($discount): string => $discount->code, $edited->discounts), 'priced as at the moment the edit began');
        self::assertSame(['60', '6'], [$edited->subtotal, $edited->discountTotal]);
    }
}
