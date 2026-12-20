<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Invoicing\Domain\InvoiceSettings;
use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the invoice settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then every choice as it was saved, each save replacing the one before.
 */
abstract class InvoiceSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): InvoiceSettingsRepository;

    public function testTheDefaultsUntilSavedThenTheChoiceAsSaved(): void
    {
        $settings = $this->settings();
        self::assertEquals(new InvoiceSettings(), $settings->load());

        $chosen = new InvoiceSettings('Orilla Ltd', "1 Vitosha Blvd\nSofia", 'BG123456789', '123456789', 'IBAN BG80 BNBG 9661 1020 3456 78', 'Thank you — C:\shop', 'F-', 'K-', false, false, InvoiceSettings::CII, '+359 2 123 456', 'invoices@example.com', '9947:BG123456789');
        $settings->save($chosen);
        self::assertEquals($chosen, $settings->load(), 'every choice, a backslash and a new line kept');

        $settings->save(new InvoiceSettings('Orilla Ltd'));
        self::assertEquals(new InvoiceSettings('Orilla Ltd'), $settings->load(), 'a save replaces the one before');
    }
}
