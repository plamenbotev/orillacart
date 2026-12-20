<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Invoicing\Application\Dto\Seller;
use OrillaCart\Invoicing\Application\Dto\UpdateInvoiceSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** A change of one part of the invoice settings keeps every other (PLAN 1217): none is copied by hand. */
final class InvoiceSettingsChangesTest extends TestCase
{
    public function testEachPartialChangeKeepsTheRest(): void
    {
        $shop = new TestShop();
        $all = new UpdateInvoiceSettings('Lamps Ltd', "1 Vitosha Blvd\nSofia", 'BG123456789', '201234567', 'IBAN BG00', 'Thank you', 'F-', 'C-', false, false, 'ubl', '+359 2 000 0000', 'invoices@lamps.example', '9947:BG123456789');
        $before = $shop->invoices->updateSettings($all);

        $banked = $shop->invoices->changeBankDetails('IBAN BG11');
        self::assertEquals(['bankDetails' => 'IBAN BG11'] + get_object_vars($before), get_object_vars($banked));

        $noted = $shop->invoices->addFooterNote('No VAT: not registered.');
        self::assertEquals(['footer' => "Thank you\nNo VAT: not registered."] + get_object_vars($banked), get_object_vars($noted));

        $sold = $shop->invoices->changeSeller(new Seller('Lamps Holding', 'Plovdiv', 'BG999999999', '209999999', '+359 32 000 000', 'hq@lamps.example'));
        self::assertEquals(['legalName' => 'Lamps Holding', 'address' => 'Plovdiv', 'vatNumber' => 'BG999999999', 'companyNumber' => '209999999', 'phone' => '+359 32 000 000', 'email' => 'hq@lamps.example'] + get_object_vars($noted), get_object_vars($sold));
    }
}
