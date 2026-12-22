<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use PHPUnit\Framework\TestCase;

/**
 * OrillaCart Extensions ships copies of its own of the libraries it uses (its composer.lock), while the tests run it on the
 * shop's: both are the same versions, so what is tested is what ships.
 */
final class SameLibrariesTest extends TestCase
{
    public function testOrillaCartExtensionsShipsTheVersionsItIsTestedWith(): void
    {
        $root = \dirname(__DIR__, 3);
        $theirs = self::versions($root . '/companions/orillacart-extensions/composer.lock');

        self::assertNotSame([], $theirs);
        self::assertSame(array_intersect_key(self::versions($root . '/composer.lock'), $theirs), $theirs, 'In companions/orillacart-extensions: composer update --with <library>:<the shop\'s version> …');
    }

    /** @return array<string, string> by the library's name */
    private static function versions(string $lock): array
    {
        $read = json_decode((string) file_get_contents($lock), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($read);
        self::assertIsArray($read['packages']);
        $versions = [];
        foreach ($read['packages'] as $package) {
            self::assertIsArray($package);
            self::assertIsString($package['name']);
            self::assertIsString($package['version']);
            $versions[$package['name']] = $package['version'];
        }
        ksort($versions);

        return $versions;
    }
}
