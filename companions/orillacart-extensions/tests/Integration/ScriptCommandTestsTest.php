<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Application\ScriptTests;
use OrillaCart\Scripting\Application\TestIsolation;
use OrillaCart\Scripting\Infrastructure\WordPress\ScriptCommand;

/**
 * `wp orillacart script test file.ocs` leaves in the shop nothing its tests made (PLAN 1039): a test's product
 * and order are undone as they are when the Extensions screen runs it.
 */
final class ScriptCommandTestsTest extends RestTestCase
{
    public function testWhatATestMadeIsUndoneWhenTheCommandRunsIt(): void
    {
        $container = self::kernel()->container();
        $scripts = $container->get(Scripts::class);
        $isolation = $container->get(TestIsolation::class);
        self::assertInstanceOf(Scripts::class, $scripts);
        self::assertInstanceOf(TestIsolation::class, $isolation);
        $command = new ScriptCommand($scripts, new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock()), $isolation);
        $source = <<<'OCS'
            extension "undone" { name: "Undone" }
            test "makes a product and orders it" fn() {
              let probe = shop.products.create({ name: "Command probe 1039", price: "10.00", type: "virtual", stock_mode: "always_available" })
              shop.products.publish(probe.id)
              let who = { first_name: "Ada", last_name: "Lovelace", street: "1 Navy Way", city: "Sofia", postcode: "1000", country: "BG", phone: "555" }
              let order = shop.orders.create({ email: "probe-1039@example.com", billing: who, items: [{ product_id: probe.id, quantity: 2 }] })
              assert order.lines[0].quantity == 2
            }
            OCS;

        $results = $command->results($source, []);

        self::assertSame([['makes a product and orders it', true, null]], array_map(static fn($result): array => [$result->name, $result->ok, $result->message], $results));
        self::assertSame([], get_posts(['post_type' => 'orillacart_product', 'title' => 'Command probe 1039', 'post_status' => 'any', 'fields' => 'ids']), 'the product is gone');
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(\wpdb::class, $wpdb);
        self::assertSame('0', $wpdb->get_var('SELECT COUNT(*) FROM ' . $wpdb->prefix . "orillacart_orders WHERE email = 'probe-1039@example.com'"), 'and so is its order');
    }
}
