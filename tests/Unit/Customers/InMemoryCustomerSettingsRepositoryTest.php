<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Tests\Fixtures\Customers\CustomerSettingsRepositoryContract;
use OrillaCart\Tests\Fixtures\Customers\InMemoryCustomerSettingsRepository;

/** The tests' customer settings, to the same contract as the site's (OptionCustomerSettingsRepositoryTest). */
final class InMemoryCustomerSettingsRepositoryTest extends CustomerSettingsRepositoryContract
{
    protected function customerSettings(): CustomerSettingsRepository
    {
        return new InMemoryCustomerSettingsRepository();
    }
}
