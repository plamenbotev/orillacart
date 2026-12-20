<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Invoicing;

use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceSettingsRepositoryContract;
use OrillaCart\Tests\Fixtures\Invoicing\MemoryInvoiceSettings;

/** The tests' invoice settings, to the same contract as the site's (OptionInvoiceSettingsRepositoryTest). */
final class MemoryInvoiceSettingsTest extends InvoiceSettingsRepositoryContract
{
    private MemoryInvoiceSettings $settings;

    protected function setUp(): void
    {
        $this->settings = new MemoryInvoiceSettings();
    }

    protected function settings(): InvoiceSettingsRepository
    {
        return $this->settings;
    }
}
