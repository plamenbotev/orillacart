<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\TestAddOn;
use PHPUnit\Framework\Assert;

/**
 * For a test that drops every table under the shop's prefix, the add-ons' with them (OrillaCart Extensions has some):
 * what the site keeps of the steps it ran goes too, as it does when the shop is removed, so they run again.
 */
final class AddOnTablesAgain
{
    public static function dropped(): void
    {
        delete_option(AddOnTables::OPTION);
    }

    /** Makes them again, as the next request would; what registering changed in this process is put back. */
    public static function make(): void
    {
        global $wp_filter;
        Assert::assertIsArray($wp_filter);
        $hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $testAddOns = self::testAddOns();
        try {
            $extensions = new Kernel(SiteContext::now())->container()->get(WordPressExtensions::class);
            Assert::assertInstanceOf(WordPressExtensions::class, $extensions);
            Assert::assertSame([], $extensions->bringTablesUp());
        } finally {
            $wp_filter = $hooks;
            TestAddOn::$registry = $testAddOns;
        }
    }

    private static function testAddOns(): ?Registry
    {
        return TestAddOn::$registry;
    }
}
