<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Cli\ShopManagerForCommand;
use OrillaCart\Shared\Security\Capability;

/**
 * PLAN 561: a command that goes through the shop's API runs as someone who manages the shop, and says so plainly
 * when there is nobody, where it ended in the API's 401.
 */
final class ShopManagerForCommandTest extends RestTestCase
{
    protected function tearDown(): void
    {
        wp_set_current_user(0);
        parent::tearDown();
    }

    public function testACommandRunAsNobodyActsAsSomeoneWhoManagesTheShop(): void
    {
        wp_set_current_user(0);

        self::assertTrue(new ShopManagerForCommand()->become());
        self::assertTrue(user_can(get_current_user_id(), Capability::MANAGE_SHOP));
    }

    public function testTheUserNamedIsKeptAndRefusedWhenTheyDoNotManageTheShop(): void
    {
        $customer = $this->actAs('subscriber');

        self::assertFalse(new ShopManagerForCommand()->become());
        self::assertSame($customer, get_current_user_id(), 'nobody else is acted as in their place');

        $manager = $this->actAs('administrator');
        self::assertTrue(new ShopManagerForCommand()->become());
        self::assertSame($manager, get_current_user_id());
    }

    public function testWithNobodyToActAsItSaysSo(): void
    {
        wp_set_current_user(0);
        $nobody = static fn(array $capabilities): array => array_diff_key($capabilities, [Capability::MANAGE_SHOP => true]);
        add_filter('user_has_cap', $nobody);
        try {
            self::assertFalse(new ShopManagerForCommand()->become());
        } finally {
            remove_filter('user_has_cap', $nobody);
        }
    }
}
