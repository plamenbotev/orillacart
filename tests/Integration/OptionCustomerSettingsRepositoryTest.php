<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerSettingsRepositoryContract;

/** The customer settings as the site keeps them, to the same contract as the tests' (InMemoryCustomerSettingsRepositoryTest). */
final class OptionCustomerSettingsRepositoryTest extends CustomerSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionCustomerSettingsRepository::OPTION, null);
        delete_option(OptionCustomerSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionCustomerSettingsRepository::OPTION) : update_option(OptionCustomerSettingsRepository::OPTION, $this->before, true);
    }

    protected function customerSettings(): CustomerSettingsRepository
    {
        return new OptionCustomerSettingsRepository();
    }
}
