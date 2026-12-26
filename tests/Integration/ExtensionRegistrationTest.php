<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Payment\Application\Gateway\CashOnDelivery;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\TestAddOn;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Translations\Application\WordLists;
use PHPUnit\Framework\TestCase;

/**
 * Add-ons registering on the real orillacart_extensions action: one that throws is logged and left out whole, and the
 * ones after it still register; one hooked after the action ran is warned of.
 */
final class ExtensionRegistrationTest extends TestCase
{
    public function testAnAddOnThatThrowsIsLeftOutWholeAndTheOthersAreRegistered(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $hook = $wp_filter[WordPressExtensions::ACTION] ?? null;
        // A copy: adding to the action changes the hook in place.
        $before = $hook instanceof \WP_Hook ? clone $hook : null;
        // The test add-on keeps the registry it was given last: this one only answers "not read" (review OC-011).
        $addOnsRegistry = TestAddOn::$registry;
        $logger = new MemoryLogger();
        $registry = LoneRegistry::with($logger);
        try {
            // Only these two: the test site's own add-on takes the same id.
            remove_all_actions(WordPressExtensions::ACTION);
            add_action(WordPressExtensions::ACTION, static function (Registry $registry): void {
                $registry->paymentGateway(new CashOnDelivery());
                $registry->shippingMethod(new TestShipMethod());
                throw new \RuntimeException('Broken add-on');
            });
            add_action(WordPressExtensions::ACTION, static function (Registry $registry): void {
                $registry->shippingMethod(new TestShipMethod());
                $registry->keepsNoPersonalData();
            }, 20);

            $methods = $registry->shippingMethods();
            $gateways = array_map(static fn(PaymentGateway $gateway): string => $gateway->id(), $registry->paymentGateways());
        } finally {
            if ($before === null) {
                unset($wp_filter[WordPressExtensions::ACTION]);
            } else {
                $wp_filter[WordPressExtensions::ACTION] = $before;
            }
            TestAddOn::$registry = $addOnsRegistry;
        }

        self::assertSame([TestShipMethod::ID], array_map(static fn(ShippingMethod $method): string => $method->id(), $methods));
        self::assertNotContains(new CashOnDelivery()->id(), $gateways, 'nothing of what it registered before it threw');
        self::assertCount(1, $logger->records, 'its id is free for the add-on after it');
        self::assertSame('error', $logger->records[0]['level'] ?? null);
        $callback = $logger->records[0]['context']['callback'] ?? null;
        self::assertIsString($callback);
        self::assertStringContainsString('a closure in ' . __FILE__, $callback);
    }

    public function testAnAddOnThatDoesNotSayWhatItKeepsOfPeopleIsLeftOut(): void
    {
        $logger = new MemoryLogger();
        $registry = LoneRegistry::silent($logger, static fn(Registry $registry) => $registry->shippingMethod(new TestShipMethod()));

        self::assertNotContains(TestShipMethod::ID, array_map(static fn(ShippingMethod $method): string => $method->id(), $registry->shippingMethods()));
        self::assertStringContainsString('keepsNoPersonalData()', print_r($logger->records[0]['context']['message'] ?? null, true));
    }

    public function testAnAddOnHookedAfterTheActionRanIsWarnedOfOnce(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $hook = $wp_filter[WordPressExtensions::ACTION] ?? null;
        $before = $hook instanceof \WP_Hook ? clone $hook : null;
        // The test add-on keeps the registry it was given last: this one only answers "not read" (review OC-011).
        $addOnsRegistry = TestAddOn::$registry;
        $logger = new MemoryLogger();
        $registry = LoneRegistry::with($logger, words: static fn(): WordLists => SiteWiring::get(WordLists::class));
        try {
            $first = $registry->shippingMethods();
            $inTime = self::warnings($logger);
            add_action(WordPressExtensions::ACTION, static function (Registry $registry): void {
                $registry->shippingMethod(new TestShipMethod());
                $registry->keepsNoPersonalData();
            });

            $methods = $registry->shippingMethods();
            $registry->paymentGateways();
        } finally {
            if ($before === null) {
                unset($wp_filter[WordPressExtensions::ACTION]);
            } else {
                $wp_filter[WordPressExtensions::ACTION] = $before;
            }
            TestAddOn::$registry = $addOnsRegistry;
        }

        self::assertSame([], $inTime, 'the add-ons hooked in time are not warned of');
        self::assertSame($first, $methods, 'the action does not run again');
        self::assertCount(1, self::warnings($logger));
        $callback = self::warnings($logger)[0]['context']['callback'] ?? null;
        self::assertIsString($callback);
        self::assertStringContainsString('a closure in ' . __FILE__, $callback);
    }

    /** @return list<array{level: string, message: string, context: array<mixed>}> */
    private static function warnings(MemoryLogger $logger): array
    {
        return array_values(array_filter($logger->records, static fn(array $record): bool => $record['level'] === 'warning'));
    }
}
