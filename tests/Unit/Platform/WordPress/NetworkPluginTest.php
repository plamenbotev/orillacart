<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use PHPUnit\Framework\TestCase;

/**
 * Network Updates for OrillaCart (network.php) ships in the shop's folder and may define the version before the shop does.
 */
final class NetworkPluginTest extends TestCase
{
    public function testItHasTheShopsVersion(): void
    {
        $root = \dirname(__DIR__, 4);
        $shop = (string) file_get_contents($root . '/orillacart.php');
        $network = (string) file_get_contents($root . '/network.php');

        self::assertSame(1, preg_match("/define\\('ORILLACART_VERSION', '([^']+)'\\)/", $shop, $version));
        self::assertStringContainsString("define('ORILLACART_VERSION', '" . $version[1] . "')", $network);
        self::assertSame(1, preg_match('/^ \* Version:\s+' . preg_quote($version[1], '/') . '$/m', $network));
        self::assertSame(1, preg_match('/^ \* Network:\s+true$/m', $network));
    }

    /**
     * A plugin that says "Requires Plugins: orillacart" needs the shop on. WordPress lists plugins by name, and takes the
     * last of the folder for the one meant (PLAN 1316).
     */
    public function testWordPressTakesTheShopForThePluginOfTheFolder(): void
    {
        $names = array_map(static function (string $file): string {
            self::assertSame(1, preg_match('/^ \* Plugin Name:\s+(.+)$/m', (string) file_get_contents(\dirname(__DIR__, 4) . $file), $name));

            return $name[1];
        }, ['/orillacart.php', '/network.php']);

        self::assertGreaterThan(0, strnatcasecmp($names[0], $names[1]));
    }
}
