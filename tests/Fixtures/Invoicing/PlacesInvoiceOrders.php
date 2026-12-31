<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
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

/** The two-item order shared by the invoice page, electronic invoice and printed PDF checks. */
trait PlacesInvoiceOrders
{
    private TestShop $shop;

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
}
