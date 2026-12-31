<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Geography\Domain\UnknownCountry;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SavePickupLocation;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveImportRegistration;
use OrillaCart\Tax\Application\Dto\SaveImportSchemes;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * A shop in Bulgaria whose goods go straight to the customer from outside the EU, from Japan here: every sale of them
 * is an import where the customer is, at home too (PLAN 1538).
 */
final class GoodsFromAbroadTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('DE', null, '19', 'MwSt'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::EuDestination, $vat, false, true));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('80', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(11, 'E-book');
        $this->shop->products->save(11, new SaveProduct('10', type: 'virtual'));
        $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Everywhere', '10')]));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->vies->known = ['DE123456789' => 'Muster GmbH'];
        $this->from('JP');
        $this->register('IM1000000001');
    }

    public function testGoodsUpToTheLimitAreTaxedUnderTheSchemeAtHomeToo(): void
    {
        $germany = $this->summary($this->cart(), 'DE');
        self::assertSame(['ioss', false, '17.1'], [$germany->importScheme, $germany->importCharges, $this->tax($germany)], '19 % of 80 and the shipping');
        $home = $this->summary($this->cart(), 'BG');
        self::assertSame(['ioss', '18'], [$home->importScheme, $this->tax($home)]);

        $this->from(null);
        self::assertNull($this->summary($this->cart(), 'DE')->importScheme, 'sent from Bulgaria it is a sale inside the EU');
    }

    public function testGoodsOverTheLimitAreTaxedAtTheBorder(): void
    {
        $over = $this->summary($this->cart(2), 'DE');

        self::assertSame(['ioss', true, '0'], [$over->importScheme, $over->importCharges, $this->tax($over)]);
    }

    public function testWithNoNumberNoVatIsChargedAndTheCustomerIsTold(): void
    {
        $this->register(null);

        $summary = $this->summary($this->cart(), 'DE');

        self::assertSame([true, '0'], [$summary->importCharges, $this->tax($summary)]);
    }

    public function testABusinessGetsNoReverseChargeForGoodsImportedToIt(): void
    {
        $goods = $this->summary($this->cart(), 'DE', vat: 'DE123456789');
        self::assertSame([false, 'ioss', 'The goods are sent from outside the EU, so the reverse charge does not apply to them.'], [$goods->reverseCharge, $goods->importScheme, $goods->vatMessage]);

        $this->from(null);
        self::assertTrue($this->summary($this->cart(), 'DE', vat: 'DE123456789')->reverseCharge, 'sent from Bulgaria');

        $this->from('FR');
        self::assertTrue($this->summary($this->cart(), 'DE', vat: 'DE123456789')->reverseCharge, 'sent from France');
        $this->from('DE');
        self::assertFalse($this->summary($this->cart(), 'DE', vat: 'DE123456789')->reverseCharge, 'they never leave Germany');
    }

    public function testWhatIsNotSentIsNoImport(): void
    {
        $download = $this->summary($this->cart(1, 11), 'DE');
        self::assertSame([null, false], [$download->importScheme, $download->importCharges]);

        $pickup = $this->shop->carriers->create(new SaveCarrier('Pickup', pickupLocations: [new SavePickupLocation('sofia', 'Sofia shop', '1 Vitosha Blvd, 1000 Sofia')]))->id;
        $collected = $this->summary($this->cart(2), 'DE', option: "pickup:{$pickup}:sofia");
        self::assertSame([null, false, '32'], [$collected->importScheme, $collected->importCharges, $this->tax($collected)], 'handed over in Sofia: Bulgarian VAT');
    }

    /** They never were in Bulgaria: the invoice keeps that, whatever the settings say later. */
    public function testTheInvoiceCallsThemNoExport(): void
    {
        $this->shop->invoices->updateSettings(new UpdateInvoiceSettings('Lamps Ltd', vatNumber: 'BG123456789'));
        $abroad = $this->invoiced();
        $this->from(null);
        $exported = $this->invoiced();

        self::assertStringContainsString('<p>Import VAT and duties, where due, are paid by the customer on delivery.', $this->page($abroad));
        self::assertStringNotContainsString('export', $this->page($abroad));
        self::assertStringContainsString('VAT-exempt export', $this->page($exported));
        self::assertSame(['Exempt from VAT', 'Export outside the EU'], array_map($this->reason(...), [$abroad, $exported]));
    }

    public function testACountryThatIsNoneIsRefused(): void
    {
        $this->expectException(UnknownCountry::class);
        $this->shop->settingsService->update(new UpdateSettings('EUR', null, 'kg', 'cm', 'BG', null, goodsFrom: 'XX'));
    }

    private function from(?string $country): void
    {
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', goodsFrom: $country));
    }

    private function register(?string $number): void
    {
        $this->shop->importSchemes->save(new SaveImportSchemes([new SaveImportRegistration('ioss', $number, '150')]));
    }

    private function cart(int $quantity = 1, int $product = 10): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart($product, quantity: $quantity))->newToken);
    }

    private function summary(CartOwner $owner, string $country, ?string $option = null, ?string $vat = null): CheckoutView
    {
        return $this->shop->checkoutSummary->summary($owner, new CheckoutDetails($country, null, $country, shippingOption: $option, vatNumber: $vat));
    }

    private function tax(CheckoutView $summary): string
    {
        return (string) array_reduce($summary->taxes, static fn(Money $sum, $tax): Money => $sum->add(Money::of($tax->total)), Money::zero());
    }

    /** A paid order to the US, and its invoice's number. */
    private function invoiced(): string
    {
        $owner = $this->cart();
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Main Street', 'Albany', '12207', 'US', '+1 518 0000000', state: 'NY'), shippingOption: $this->summary($owner, 'US')->shippingOption, payment: 'bank_transfer'));
        $this->shop->orderPayments->markPaidByShop($placed->number, '', 7);

        return $this->shop->invoices->ofOrder($placed->number)[0]->number;
    }

    private function page(string $number): string
    {
        return $this->shop->templates->render('invoices/document.html.twig', ['document' => $this->shop->invoices->issued($number), 'locale' => 'en-US']);
    }

    /** What the e-invoice says of its goods without VAT. */
    private function reason(string $number): string
    {
        $xml = $this->shop->eInvoices->xml($this->shop->invoices->issued($number), 'ubl');

        return preg_match('#<cbc:TaxExemptionReason>([^<]*)<#', $xml, $match) === 1 ? $match[1] : '';
    }
}
