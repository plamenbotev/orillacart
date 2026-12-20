<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Domain\AccountMode;
use OrillaCart\Customers\Domain\CustomerSettings;
use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the customer settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then every choice as saved, the shop's own customer role always among the customers' roles.
 */
abstract class CustomerSettingsRepositoryContract extends TestCase
{
    abstract protected function customerSettings(): CustomerSettingsRepository;

    public function testTheDefaultsUntilSaved(): void
    {
        self::assertEquals(new CustomerSettings(), $this->customerSettings()->load());
    }

    public function testEveryChoiceIsKeptAsSaved(): void
    {
        $settings = $this->customerSettings();
        $chosen = new CustomerSettings(AccountMode::Required, false, ['customer', 'subscriber']);
        $settings->save($chosen);

        self::assertEquals($chosen, $settings->load(), 'every choice, none at its default');
        self::assertSame([CustomerSettings::CUSTOMER_ROLE, 'customer', 'subscriber'], $settings->load()->roles);

        $settings->save(new CustomerSettings(AccountMode::Disabled, roles: []));
        self::assertEquals(new CustomerSettings(AccountMode::Disabled, roles: []), $settings->load(), 'the later save replaces the earlier');
        self::assertSame([CustomerSettings::CUSTOMER_ROLE], $settings->load()->roles, 'no roles chosen: the shop\'s own alone, not the defaults');
    }
}
