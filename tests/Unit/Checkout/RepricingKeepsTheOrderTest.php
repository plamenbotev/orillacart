<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\AddOrderCharge;
use OrillaCart\Checkout\Application\Dto\AdjustOrderPrice;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Cart\CartLineType;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\Cart\KeptItem;
use OrillaCart\Extension\Checkout\CheckoutField;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\AdjustmentView;
use OrillaCart\Ordering\Application\Dto\LineTaxView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Domain\Charge;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveImportRegistration;
use OrillaCart\Tax\Application\Dto\SaveImportSchemes;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An order priced again unchanged is the order it was (design 79, PLAN 1075): editing it as it is, or adding a charge
 * and taking it off, leaves its lines, their types, taxes and totals as they were; and a failed order paid again as
 * it was is accepted. One case for each thing a hand-built repricing forgot: a free gift and an add-on's line (F11), a
 * goodwill change and a shop's charge (F14), an adjuster that reads the checkout's answers (F14), goods at home under a
 * business's reverse charge (F13), goods under an import scheme with prices that include tax (F4), and a price the
 * shop set (F14).
 */
final class RepricingKeepsTheOrderTest extends TestCase
{
    private TestShop $shop;
    private int $rate;

    /** @return iterable<string, array{string}> */
    public static function orders(): iterable
    {
        foreach (['gift', 'addOn', 'goodwill', 'shopCharge', 'answers', 'reverseCharge', 'importScheme', 'shopPrice'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('orders')]
    public function testAnOrderPricedAgainUnchangedIsTheOrderItWas(string $case): void
    {
        $number = $this->orderOf($case);
        $before = self::kept($this->shop->orders->order($number));

        $this->shop->editing->edit($number, self::asItIs($this->shop->orders->order($number)), 7);
        self::assertSame($before, self::kept($this->shop->orders->order($number)), 'edited as it is');

        $charged = $this->shop->editing->addCharge($number, new AddOrderCharge('Card', '1', 1), 7);
        $card = array_find($charged->charges, static fn(OrderLineView $line): bool => $line->name === 'Card');
        self::assertNotNull($card);
        $this->shop->editing->removeCharge($number, $card->position, 7);
        self::assertSame($before, self::kept($this->shop->orders->order($number)), 'a charge added and taken off');
    }

    #[DataProvider('orders')]
    public function testAFailedOrderAsItWasIsPaidAgain(string $case): void
    {
        $number = $this->orderOf($case);
        $this->shop->orderPayments->fail($number, 'Declined.');

        $paid = $this->shop->payNow->pay($this->shop->receipts->issue($number), new PayOrder('bank_transfer'));

        self::assertSame('on_hold', $paid->status);
    }

    /** F4: a goodwill change of 1 takes 1 off an order of goods over the scheme's limit, and changes nothing else. */
    public function testAGoodwillChangeTakesOffWhatItSaysAndKeepsTheImportDecision(): void
    {
        $number = $this->importScheme();
        $order = $this->shop->orders->order($number);
        self::assertSame(['ioss', null, '0', '168.33'], [$order->importScheme, $order->importNumber, $order->itemsTax, $order->total], 'over the limit: exported, the customer paying at the border');

        $adjusted = $this->shop->editing->adjust($number, new AdjustOrderPrice('-1', 'Goodwill', 0), 7);

        self::assertSame(['ioss', null, '0', '8.33', '167.33'], [$adjusted->importScheme, $adjusted->importNumber, $adjusted->itemsTax, $adjusted->shippingTotal, $adjusted->total]);
    }

    /** F4: an edit that changes the goods decides again, on what they are worth without the tax they carry. */
    public function testAnEditOfTheGoodsDecidesTheImportSchemeOnTheirWorth(): void
    {
        $number = $this->importScheme();

        $edited = $this->shop->editing->edit($number, new EditOrderItems([new EditedItem(10, 1, unitPrice: '159', line: 0)], $this->shop->orders->order($number)->shippingOption), 7);

        self::assertSame([null, '0'], [$edited->importNumber, $edited->itemsTax], '159 is still over 150');
        $cheaper = $this->shop->editing->edit($number, new EditOrderItems([new EditedItem(10, 1, unitPrice: '140', line: 0)], $edited->shippingOption), 7);
        self::assertSame(['ioss', 'IM2760000001'], [$cheaper->importScheme, $cheaper->importNumber], 'now it is under the limit: the shop charges the tax, and the order says so');
        self::assertNotSame('0', $cheaper->itemsTax);
    }

    /** F14: a price the shop set stands when a failed order is paid again; one from the catalog follows the catalog. */
    public function testOnlyThePricesTheShopSetStandWhenAFailedOrderIsPaidAgain(): void
    {
        $number = $this->shopPrice();
        $this->shop->products->save(10, new SaveProduct('31', weight: '1'));
        $this->shop->orderPayments->fail($number, 'Declined.');

        self::assertSame('on_hold', $this->shop->payNow->pay($this->shop->receipts->issue($number), new PayOrder('bank_transfer'))->status, 'the lamp is the shop\'s 25 whatever the catalog says');
    }

    private function orderOf(string $case): int
    {
        return match ($case) {
            'gift' => $this->gift(),
            'addOn' => $this->addOn(),
            'goodwill' => $this->goodwill(),
            'shopCharge' => $this->shopCharge(),
            'answers' => $this->answers(),
            'reverseCharge' => $this->reverseCharge(),
            'importScheme' => $this->importScheme(),
            default => $this->shopPrice(),
        };
    }

    private function base(string $country = 'BG', bool $inclusive = false): int
    {
        $this->shop = new TestShop();
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, $country, $country === 'US' ? 'NY' : null));
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('DE', null, '19', 'MwSt'));
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('US', 'NY', '20', 'Sales tax'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat, $inclusive, true));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct($inclusive ? '192' : '30', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('10', 'virtual'));
        $this->shop->content->add(30, 'Shade');
        $this->shop->products->save(30, new SaveProduct('12', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(40, 'Deposit');
        $this->shop->products->save(40, new SaveProduct('0.25', 'virtual', stockMode: 'always_available'));
        $this->rate = $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Everywhere', $inclusive ? '10' : '5')]))->rates[0]->id;
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));

        return $vat;
    }

    private function gift(): int
    {
        $this->base();
        $this->shop->coupons->create(new SaveCoupon('', 'free_gift', '0', 'Shade with a lamp', productIds: [10], combines: true, automatic: true, getQuantity: 1, giftProductId: 30));
        $number = $this->place($this->cart());
        self::assertSame(['item', 'given'], array_map(static fn(OrderLineView $line): string => $line->type, $this->shop->orders->order($number)->lines));

        return $number;
    }

    private function addOn(): int
    {
        $this->base();
        $this->shop->extensions->cartLineTypes = [new class implements CartLineType {
            public function id(): string
            {
                return 'deposit';
            }

            public function label(): string
            {
                return 'Deposit';
            }

            public function removable(): bool
            {
                return false;
            }

            public function lines(CheckedCart $cart): array
            {
                $lamps = array_sum(array_map(static fn(CheckedLine $line): int => $line->productId === 10 ? $line->quantity : 0, $cart->lines));

                return $lamps === 0 ? [] : [new KeptItem(40, $lamps)];
            }
        }];
        $number = $this->place($this->cart(2));
        self::assertSame(['item', 'add_on'], array_map(static fn(OrderLineView $line): string => $line->type, $this->shop->orders->order($number)->lines));

        return $number;
    }

    private function goodwill(): int
    {
        $this->base();
        $number = $this->place($this->cart());
        $this->shop->editing->adjust($number, new AdjustOrderPrice('-1', 'Goodwill', 0), 7);

        return $number;
    }

    private function shopCharge(): int
    {
        $this->base();
        $number = $this->place($this->cart());
        $this->shop->editing->addCharge($number, new AddOrderCharge('Gift wrapping', '2', 1, true), 7);

        return $number;
    }

    private function answers(): int
    {
        $this->base();
        $this->shop->extensions->fields[] = new CheckoutField('use_points', 'Use my points', CheckoutField::CHECKBOX, CheckoutField::ORDER);
        $this->shop->extensions->orderAdjusters[] = new class implements OrderAdjuster {
            public function id(): string
            {
                return 'points';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                return ($query->fields['use_points'] ?? null) === '1' ? [new Adjustment('Points', '-5.00', null, '500 points')] : [];
            }
        };
        $number = $this->place($this->cart(), fields: ['use_points' => true]);
        self::assertSame('5', $this->shop->orders->order($number)->discountTotal);

        return $number;
    }

    private function reverseCharge(): int
    {
        $this->base();
        $this->shop->vies->known = ['DE123456789' => 'Muster GmbH'];
        $owner = $this->cart();
        $this->shop->cartAdding->add($owner, new AddToCart(20));
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('einkauf@muster.de', new AddressData('Max', 'Muster', 'Hauptstr. 1', 'Berlin', '10115', 'DE', '+49 30 000000'), new AddressData('Max', 'Muster', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer', vatNumber: 'DE123456789'));
        $order = $this->shop->orders->order($placed->number);
        self::assertSame([true, '6'], [$order->reverseCharge, $order->itemsTax], 'the e-book under the reverse charge; the lamp, delivered in Sofia, with VAT');

        return $placed->number;
    }

    private function importScheme(): int
    {
        // A shop in New York whose prices include its 20 %: a lamp of 192 is 160 to a customer abroad.
        $this->base('US', true);
        $this->shop->importSchemes->save(new SaveImportSchemes([new SaveImportRegistration('ioss', 'IM2760000001', '150')]));

        return $this->place($this->cart(), new AddressData('Ada', 'Lovelace', '1 Unter den Linden', 'Berlin', '10117', 'DE', '+49 30 000000'));
    }

    private function shopPrice(): int
    {
        $this->base();

        return $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::sofia(), [new EditedItem(10, 2, unitPrice: '25')], shippingOption: "rate:{$this->rate}", payment: 'bank_transfer'), 7)->number;
    }

    private function cart(int $lamps = 1): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: $lamps))->newToken);
    }

    /** @param array<string, string|bool> $fields */
    private function place(CartOwner $owner, ?AddressData $to = null, array $fields = []): int
    {
        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $to ?? self::sofia(), shippingOption: "rate:{$this->rate}", payment: 'bank_transfer', fields: $fields))->number;
    }

    private static function sofia(): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }

    private static function asItIs(OrderView $order): EditOrderItems
    {
        return new EditOrderItems(array_map(static fn(OrderLineView $line): EditedItem => new EditedItem($line->productId, $line->quantity, $line->optionIds, $line->unitPrice, $line->bundleChoices, $line->position), $order->lines), $order->shippingOption, $order->pickupPointId);
    }

    /** @return array<string, mixed> what the order is, without the keys and places a reprice gives anew */
    private static function kept(OrderView $order): array
    {
        $line = static fn(OrderLineView $line): array => [
            $line->name,
            $line->type,
            $line->givenBy,
            $line->addOn,
            $line->quantity,
            $line->unitPrice,
            $line->total,
            $line->discount,
            $line->tax,
            array_map(static fn(LineTaxView $tax): array => [$tax->name, $tax->percent, $tax->amount], $line->taxes),
            array_map(static fn(AdjustmentView $change): array => [$change->kind, $change->label, $change->amount], $line->adjustments),
            $line->charge['source'] ?? null,
        ];

        return [
            'lines' => array_map($line, $order->lines),
            'charges' => array_map($line, array_values(array_filter($order->charges, static fn(OrderLineView $charge): bool => $charge->charge === null || $charge->charge['source'] !== Charge::SHOP || $charge->name !== 'Card'))),
            'totals' => [$order->subtotal, $order->discountTotal, $order->itemsTax, $order->shippingTotal, $order->shippingTax, $order->feesTotal, $order->feesTax, $order->total],
            'tax' => [$order->reverseCharge, $order->importScheme, $order->importNumber, Money::of($order->tax)->toFixed()],
        ];
    }
}
