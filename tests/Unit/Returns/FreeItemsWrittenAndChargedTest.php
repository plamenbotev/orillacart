<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveAttribute;
use OrillaCart\Catalog\Application\Dto\SaveOption;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\AnswerReturn;
use OrillaCart\Returns\Application\Dto\RefundReturn;
use OrillaCart\Returns\Application\Dto\RequestReturn;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * What an independent read of the free items' fixes found: several free items of the shopper's own, another
 * discount or a price by quantity on the same line, a dearer variation taken as the gift, and a free item charged
 * again by every return.
 */
final class FreeItemsWrittenAndChargedTest extends TestCase
{
    public function testSeveralOwnItemsMadeFreeAreTheOnesWrittenAsGiven(): void
    {
        $shop = self::shop(FreeItemsOnReturn::Spread);
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 1, get 1 free', productIds: [10], automatic: true, buyQuantity: 1, getQuantity: 1));

        $order = self::order($shop, [[10, 4, []]]);

        self::assertSame([[2, '0', false], [2, '200', true]], self::written($order));
        self::assertSame('205', (string) (float) $order->total);
    }

    public function testAnotherDiscountOnTheLineDoesNotHideTheFreeItem(): void
    {
        $shop = self::shop(FreeItemsOnReturn::Spread);
        $shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Ten off', automatic: true, combines: true));
        $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 1, get 1 free', productIds: [10], automatic: true, buyQuantity: 1, getQuantity: 1, combines: true));

        $order = self::order($shop, [[10, 2, []]]);

        self::assertSame([[1, '10', false], [1, '100', true]], self::written($order));
        self::assertSame('95', (string) (float) $order->total);
    }

    public function testADearerVariationIsNotTheGift(): void
    {
        $shop = self::shop(FreeItemsOnReturn::Spread);
        $view = $shop->products->save(30, new SaveProduct('60', weight: '1', stockMode: 'always_available', attributes: [new SaveAttribute('Size', [new SaveOption('Small'), new SaveOption('Large')])]));
        $ids = [];
        foreach ($view->attributes as $attribute) {
            foreach ($attribute->options as $option) {
                $ids[$option->name] = $option->id;
            }
        }
        $shop->products->addVariation(30, new SaveVariation([$ids['Small']], '60', stockMode: 'always_available'));
        $shop->products->addVariation(30, new SaveVariation([$ids['Large']], '200', stockMode: 'always_available'));
        $shop->coupons->create(new SaveCoupon('', 'free_gift', '0', 'A shade with a lamp', productIds: [10], automatic: true, getQuantity: 1, giftProductId: 30));

        self::assertSame('305', (string) (float) self::order($shop, [[30, 1, [$ids['Large']]], [10, 1, []]])->total, 'the large one is paid');
        self::assertSame('105', (string) (float) self::order($shop, [[30, 1, [$ids['Small']]], [10, 1, []]])->total, 'the cheapest is the gift');
    }

    public function testAFreeItemNoLongerEarnedIsChargedOnceHoweverTheItemsGoBack(): void
    {
        foreach ([[[0, 1], [0, 1], [1, 1]], [[1, 1], [0, 1], [0, 1]], [[0, 2], [1, 1]]] as $returns) {
            $shop = self::shop(FreeItemsOnReturn::Charged);
            $shop->coupons->create(new SaveCoupon('', 'buy_get', '100', 'Buy 2, get 1 free', productIds: [10], automatic: true, buyQuantity: 2, getQuantity: 1));
            $order = self::order($shop, [[10, 3, []]]);
            self::assertSame([[2, '0', false], [1, '100', true]], self::written($order));
            $shop->orderPayments->markPaid($order->number, null);
            $shop->orders->changeStatus($order->number, new ChangeOrderStatus('shipped'), 7);
            $receipt = $shop->receipts->issue($order->number);
            $refunded = 0.0;
            foreach ($returns as [$line, $quantity]) {
                $return = $shop->returns->request($receipt, new RequestReturn([new ReturnItem($line, $quantity)], 'no_longer_needed'));
                $shop->returns->approve($return->id, new AnswerReturn(), 7);
                $shop->returns->receive($return->id, 7);
                $refunded += (float) $shop->returns->refund($return->id, new RefundReturn(outside: true), 7)->amount;
            }

            self::assertSame(200.0, $refunded, 'all of it back, all that was paid refunded: ' . json_encode($returns, JSON_THROW_ON_ERROR));
        }
    }

    private static function shop(FreeItemsOnReturn $policy): TestShop
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', returnDays: 30, freeItemsOnReturn: $policy));
        $shop->content->add(10, 'Lamp');
        $shop->products->save(10, new SaveProduct('100', weight: '2', stockMode: 'always_available'));
        $shop->content->add(30, 'Shade');
        $shop->products->save(30, new SaveProduct('60', weight: '1', stockMode: 'always_available'));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        // Sent for 5, whatever the order.
        $shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]));

        return $shop;
    }

    /** @param list<array{int, int, list<int>}> $adds product, quantity, options */
    private static function order(TestShop $shop, array $adds): OrderView
    {
        $owner = new CartOwner(null);
        foreach ($adds as [$product, $quantity, $options]) {
            $owner = new CartOwner($shop->cartAdding->add($owner, new AddToCart($product, $options, $quantity))->newToken ?? $owner->token);
        }
        return $shop->orders->order($shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', null))->shippingOptions[0]->id ?? null, payment: 'bank_transfer'))->number);
    }

    /** @return list<array{int, string, bool}> each line's quantity, discount and whether it was given */
    private static function written(OrderView $order): array
    {
        return array_values(array_map(static fn(OrderLineView $line): array => [$line->quantity, (string) (float) $line->discount, $line->givenBy !== null], $order->lines));
    }
}
