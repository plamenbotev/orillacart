<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Application\Dto\GiftCardQuery;
use OrillaCart\GiftCards\Application\Dto\GiftCardSettingsView;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\RequestReturn;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1131: a shop that prices in whole forints (fewer decimals than ISO's two, as PayPal takes them) splits its
 * money in whole forints too: a return, the gift cards bought in a line, a refund's tax. One owner of a shop's
 * decimals (StoreSettings::decimalsOf()), not ISO's beside it.
 */
final class WholeForintSplitsTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->settings->save(new StoreSettings(new Currency('HUF'), 0, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', returnDays: 30));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('1000', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(20, 'Card');
        $this->shop->products->save(20, new SaveProduct('1000', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->coupons->create(new SaveCoupon('OFF', 'order_amount', '100'));
    }

    public function testAReturnInAWholeForintShopIsInWholeForints(): void
    {
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '500')]))->rates[0]->id;
        $number = $this->placed(10, "rate:{$rate}");
        $this->shop->orderPayments->markPaid($number, null);
        $this->shop->orders->changeStatus($number, new ChangeOrderStatus('shipped'), 7);

        $return = $this->shop->returns->request($this->shop->receipts->issue($number), new RequestReturn([new ReturnItem(0, 1)], 'no_longer_needed'));

        self::assertSame('967', $return->amount, 'the shop charges whole forints, and PayPal refunds only whole forints');
    }

    public function testGiftCardsBoughtInALineAreWholeForints(): void
    {
        $this->shop->giftCards->saveSettings(new GiftCardSettingsView([20], 12));
        $number = $this->placed(20, null);
        $this->shop->orderPayments->markPaid($number, null);

        $values = array_map(static fn($card): string => $card->balance, $this->shop->giftCards->page(new GiftCardQuery())->cards);
        sort($values);
        self::assertSame(['966', '967', '967'], $values, 'whole forints, the last taking what is left');
    }

    public function testARefundsTaxIsInWholeForints(): void
    {
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat));
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20, quantity: 3))->newToken);
        $number = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', self::address(), payment: 'bank_transfer'))->number;
        $this->shop->orderPayments->markPaidByShop($number, '', 7);
        self::assertSame('3600', $this->shop->orders->order($number)->total);

        $this->shop->refunds->refund($number, new MakeRefund('1000'), 7);

        self::assertSame('167', $this->shop->refunds->forOrder($number)->refunds[0]->tax, '1000 of 3600 holds 167 of the 600, not 166.67');
    }

    private function placed(int $product, ?string $shipping): int
    {
        $owner = new CartOwner(null);
        $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart($product, quantity: 3))->newToken ?? $owner->token);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('OFF'));

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', self::address(), shippingOption: $shipping, payment: 'bank_transfer'))->number;
    }

    private static function address(): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }
}
