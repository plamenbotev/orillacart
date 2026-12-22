<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use PHPUnit\Framework\TestCase;

/** Network Updates for OrillaCart: a plugin of its own whose code is the shop's network.php (PLAN 1317). */
final class NetworkPluginTest extends TestCase
{
    public function testItHasTheShopsVersion(): void
    {
        $root = \dirname(__DIR__, 4);
        $plugin = (string) file_get_contents($root . '/companions/orillacart-network/orillacart-network.php');

        self::assertSame(1, preg_match("/define\\('ORILLACART_VERSION', '([^']+)'\\)/", (string) file_get_contents($root . '/orillacart.php'), $version));
        self::assertStringContainsString("define('ORILLACART_VERSION', '" . $version[1] . "')", (string) file_get_contents($root . '/network.php'));
        self::assertSame(1, preg_match('/^ \* Version:\s+' . preg_quote($version[1], '/') . '$/m', $plugin));
        self::assertSame(1, preg_match('/^ \* Network:\s+true$/m', $plugin));
    }

    /**
     * WordPress turns on the first plugin of a folder when it installs a zip, and takes the last one for the plugin
     * another "Requires". So the shop is the only plugin of its folder, or one of the two finds the wrong one.
     */
    public function testAFolderHoldsOnePlugin(): void
    {
        $root = \dirname(__DIR__, 4);
        foreach (['' => 'orillacart.php', '/companions/orillacart-extensions' => 'orillacart-extensions.php', '/companions/orillacart-network' => 'orillacart-network.php'] as $folder => $plugin) {
            $files = glob($root . $folder . '/*.php');
            self::assertIsArray($files);
            $plugins = array_filter($files, static fn(string $file): bool => preg_match('/^[ \t\/*#@]*Plugin Name:/mi', (string) file_get_contents($file, length: 8192)) === 1);

            self::assertSame([$plugin], array_values(array_map(basename(...), $plugins)));
        }
    }
}
