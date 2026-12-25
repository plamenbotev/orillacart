<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Application\Dto\CurrencySettingsView;
use OrillaCart\Settings\Application\Dto\OfferedCurrencyView;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1156: an invoice and its e-invoice say what was charged, in the decimals it was charged in, at the rates it
 * was charged at: rounding to a cent or to a forint makes no line without tax and no rate of its own.
 */
final class InvoiceDecimalsTest extends TestCase
{
    private TestShop $shop;

    public function testAnInvoiceInWholeForintsIsInWholeForintsAndAddsUp(): void
    {
        $order = $this->paid('HUF', 0, '1990', '999');

        self::assertSame([['27', '1567', '423'], ['5', '951', '48']], $this->taxes($order, 'invoice'), 'no line of 0.07 Ft without tax');
        self::assertSame(['2518', '471', '2989', '2989', ''], $this->totals($order), 'and nothing left over as rounding');
    }

    public function testACreditNoteInWholeForintsKeepsTheRatesThatWereCharged(): void
    {
        $order = $this->paid('HUF', 0, '1990', '999');
        $this->shop->refunds->refund($order, new MakeRefund('500'), 7);

        self::assertSame([['27', '263', '71'], ['5', '158', '8']], $this->taxes($order, 'credit_note'), 'not one line at 32 %, a rate no one charged');
    }

    public function testARefundInCentsAtALowRateHasNoLineWithoutTax(): void
    {
        // The tax in 9.84 is 0.64, and 0.64 at 7 % is on 9.14: six cents out, all of it rounding.
        $order = $this->paid('EUR', null, '20.00', '20.00', '7');
        $this->shop->refunds->refund($order, new MakeRefund('9.84'), 7);

        self::assertSame([['7', '9.20', '0.64']], $this->taxes($order, 'credit_note'));
    }

    public function testAnIssuedInvoiceKeepsItsDecimalsWhenTheShopChangesThem(): void
    {
        $order = $this->paid('HUF', null, '1990.50', '999');
        $before = [$this->xml($order, 'invoice'), $this->page($order)];
        self::assertStringContainsString('2,989.50 HUF', $before[1]);

        $this->price('HUF', 0);
        self::assertSame($before, [$this->xml($order, 'invoice'), $this->page($order)]);
    }

    public function testAnOrderChargedInFillersIsInvoicedInThemInAShopThatWentOverToWholeForints(): void
    {
        $order = $this->placed('HUF', null, '1990.50', '999');
        $this->price('HUF', 0);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        self::assertStringContainsString('2,989.50 HUF', $this->page($order), 'what was charged, not 2,990');
        self::assertSame('2989.50', $this->totals($order)[2]);
    }

    public function testTwoHalfForintsDoNotBecomeTwoWholeOnesWhenTheShopChangesItsDecimals(): void
    {
        $order = $this->placed('HUF', null, '10.50', '19.50', '0');
        $this->price('HUF', 0);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        self::assertSame(['30.00', '0.00', '30.00', '30.00', ''], $this->totals($order), 'the lines add up to what was paid without rounding');
        $page = $this->page($order);
        self::assertStringContainsString('10.50 HUF', $page);
        self::assertStringContainsString('19.50 HUF', $page);
        self::assertStringContainsString('30.00 HUF', $page);
    }

    public function testAHalfForintInTheTotalUsesBothCurrencyDecimals(): void
    {
        $order = $this->placed('HUF', null, '10.50', '19', '0');
        $this->price('HUF', 0);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        self::assertSame('29.50', $this->totals($order)[2]);
        self::assertStringContainsString('29.50 HUF', $this->page($order));
    }

    public function testTheNetAmountsKeepTheirCentsEvenWhenTheTotalAndItsTaxAreWhole(): void
    {
        $order = $this->placed('HUF', null, '10.50', '19.50', '20');
        $this->price('HUF', 0);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        $xml = $this->xml($order, 'invoice');
        self::assertStringContainsString('<cbc:LineExtensionAmount currencyID="HUF">8.75</cbc:LineExtensionAmount>', $xml);
        self::assertStringContainsString('<cbc:LineExtensionAmount currencyID="HUF">16.25</cbc:LineExtensionAmount>', $xml);
        self::assertSame(['25.00', '5.00', '30.00', '30.00', ''], $this->totals($order));
    }

    public function testAWholeLineTotalDoesNotHideThePriceOfOneItem(): void
    {
        $order = $this->placed('HUF', null, '10.50', '19', '0', lamps: 2);
        $this->price('HUF', 0);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        self::assertStringContainsString('10.50 HUF', $this->page($order));
    }

    public function testAnEInvoiceHasTheTwoDecimalsTheStandardAllowsAndThePageAllThree(): void
    {
        $order = $this->paid('KWD', null, '19.905', '9.998');

        self::assertSame('29.90', $this->totals($order)[2]);
        self::assertStringContainsString('29.903 KWD', $this->page($order));
        self::assertDoesNotMatchRegularExpression('~currencyID="KWD">-?\d+\.\d{3,}</cbc:(?!PriceAmount)~', $this->xml($order, 'invoice'));
    }

    public function testTheTaxInTheShopsCurrencyIsInTheShopsDecimals(): void
    {
        $order = $this->paid('HUF', 0, '1990', '999', currency: 'EUR');

        $converted = $this->shop->invoices->issued($this->number($order, 'invoice'))->inShopCurrency;
        self::assertNotNull($converted);
        self::assertSame(['HUF', 0], [$converted['currency'], $converted['decimals']]);
        self::assertMatchesRegularExpression('/^\d+$/', $converted['total']);
        self::assertMatchesRegularExpression('~<cbc:TaxAmount currencyID="HUF">\d+</cbc:TaxAmount>~', $this->xml($order, 'invoice'));
        self::assertMatchesRegularExpression('/Total tax: \d+ HUF/', $this->page($order));
    }

    private function price(string $currency, ?int $decimals): void
    {
        $this->shop->settings->save(new StoreSettings(new Currency($currency), $decimals, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG'));
    }

    /** A lamp taxed at 27 % and a book at the reduced rate (or both at one), tax included; the order's number. */
    private function placed(string $shopCurrency, ?int $decimals, string $lamp, string $book, ?string $oneRate = null, ?string $currency = null, int $lamps = 1): int
    {
        $this->shop = new TestShop();
        $this->price($shopCurrency, $decimals);
        $standard = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $reduced = $this->shop->taxGroups->create(new SaveTaxGroup('Books'))->id;
        $this->shop->taxGroups->addRate($standard, new SaveTaxRate('BG', null, $oneRate ?? '27', 'VAT'));
        $this->shop->taxGroups->addRate($reduced, new SaveTaxRate('BG', null, '5', 'VAT reduced'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $standard, pricesIncludeTax: true));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct($lamp, 'virtual'));
        $this->shop->content->add(11, 'Book');
        $this->shop->products->save(11, new SaveProduct($book, 'virtual', taxGroupId: $oneRate === null ? $reduced : $standard));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd', "1 Vitosha Blvd\n1000 Sofia", 'BG123456789', eInvoices: 'ubl'));
        if ($currency !== null) {
            $this->shop->currencies->save(new CurrencySettingsView([new OfferedCurrencyView($currency, '0.0026')]));
            $this->shop->chosenCurrency->currency = $currency;
        }
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: $lamps))->newToken);
        $this->shop->cartAdding->add($owner, new AddToCart(11));

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Main St', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'))->number;
    }

    private function paid(string $shopCurrency, ?int $decimals, string $lamp, string $book, ?string $oneRate = null, ?string $currency = null): int
    {
        $order = $this->placed($shopCurrency, $decimals, $lamp, $book, $oneRate, $currency);
        $this->shop->orderPayments->markPaidByShop($order, '', 7);

        return $order;
    }

    private function number(int $order, string $kind): string
    {
        foreach ($this->shop->invoices->ofOrder($order) as $issued) {
            if ($issued->kind === $kind) {
                return $issued->number;
            }
        }
        self::fail("The order has no {$kind}.");
    }

    private function xml(int $order, string $kind): string
    {
        return $this->shop->eInvoices->xml($this->shop->invoices->issued($this->number($order, $kind)));
    }

    private function page(int $order): string
    {
        return $this->shop->templates->render('invoices/document.html.twig', ['document' => $this->shop->invoices->issued($this->number($order, 'invoice')), 'locale' => 'en-US']);
    }

    /** @return list<array{string, string, string}> each rate, what it is on and its tax */
    private function taxes(int $order, string $kind): array
    {
        $found = preg_match_all('~<cac:TaxSubtotal>\s*<cbc:TaxableAmount[^>]*>([^<]*)</cbc:TaxableAmount>\s*<cbc:TaxAmount[^>]*>([^<]*)</cbc:TaxAmount>.*?<cbc:Percent>([^<]*)<~s', $this->xml($order, $kind), $groups, \PREG_SET_ORDER);
        self::assertGreaterThan(0, $found);

        return array_map(static fn(array $group): array => [$group[3], $group[1], $group[2]], $groups);
    }

    /** @return list<string> net, tax, gross, prepaid and rounding of the invoice, empty for one it does not say */
    private function totals(int $order): array
    {
        $xml = $this->xml($order, 'invoice');

        return array_map(static fn(string $name): string => preg_match("~<cbc:{$name} [^>]*>([^<]*)<~", $xml, $found) === 1 ? $found[1] : '', ['TaxExclusiveAmount', 'TaxAmount', 'TaxInclusiveAmount', 'PrepaidAmount', 'PayableRoundingAmount']);
    }
}
