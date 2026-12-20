<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use OrillaCart\Invoicing\Infrastructure\WordPress\OptionInvoiceSettingsRepository;
use OrillaCart\Tests\Fixtures\Invoicing\InvoiceSettingsRepositoryContract;
use Psr\Log\NullLogger;

/** The invoice settings as the site keeps them, to the same contract as the tests' (MemoryInvoiceSettingsTest). */
final class OptionInvoiceSettingsRepositoryTest extends InvoiceSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionInvoiceSettingsRepository::OPTION, null);
        delete_option(OptionInvoiceSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionInvoiceSettingsRepository::OPTION) : update_option(OptionInvoiceSettingsRepository::OPTION, $this->before, false);
    }

    /** A new one each time, as each request reads the option again. */
    protected function settings(): InvoiceSettingsRepository
    {
        return new OptionInvoiceSettingsRepository(new NullLogger());
    }
}
