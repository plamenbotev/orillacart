<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The classes of the shop's inside that OrillaCart Extensions still uses (design 84, PLAN 1307). It moves to the public
 * API as every plugin has it, so the list only gets shorter: what it needs and the API lacks is added to the API. When
 * the list is empty, it goes with this test.
 */
final class ShopInsideTest extends TestCase
{
    private const string LIST = __DIR__ . '/../Fixtures/shop-inside.txt';

    public function testTheListOnlyGetsShorter(): void
    {
        $listed = file(self::LIST, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);
        self::assertIsArray($listed);
        $used = self::used();

        self::assertSame([], array_values(array_diff($used, $listed)), 'These are the shop\'s inside: use the public API (OrillaCart\Extension), and add there what it lacks.');
        self::assertSame([], array_values(array_diff($listed, $used)), 'No longer used: take them off tests/Fixtures/shop-inside.txt.');
    }

    /** @return list<string> */
    private static function used(): array
    {
        $companion = \dirname(__DIR__, 2);
        $shop = self::classes(\dirname($companion, 2) . '/src');
        $own = self::classes($companion . '/src');
        $used = [];
        foreach ([...self::files($companion . '/src'), ...self::files($companion . '/config'), ...self::files($companion . '/migrations'), ...(array) glob($companion . '/*.php')] as $file) {
            foreach (\PhpToken::tokenize((string) file_get_contents((string) $file)) as $token) {
                $name = ltrim($token->text, '\\');
                if ($token->is([\T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED]) && isset($shop[$name]) && !isset($own[$name]) && !str_starts_with($name, 'OrillaCart\Extension\\')) {
                    $used[$name] = true;
                }
            }
        }
        ksort($used);

        return array_keys($used);
    }

    /** @return array<string, true> */
    private static function classes(string $folder): array
    {
        $classes = [];
        foreach (self::files($folder) as $file) {
            $classes['OrillaCart\\' . str_replace('/', '\\', substr($file, \strlen($folder) + 1, -4))] = true;
        }

        return $classes;
    }

    /** @return list<string> */
    private static function files(string $folder): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
