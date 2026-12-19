<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use PHPUnit\Framework\TestCase;

/**
 * `bin/check changed` runs a group when one of its files changed since it last passed. A folder the PHP tests read
 * that is not among the php group's files lets a change there pass on the machine and fail in CI (F57, PLAN 1117:
 * docs/, which the generated-docs tests read).
 */
final class CheckGroupsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    public function testEveryFolderThePhpTestsReadIsAmongThePhpGroupsFiles(): void
    {
        preg_match("/^\\s*php\\) echo '([^']*)'/m", (string) file_get_contents(self::ROOT . '/bin/check'), $group);
        $files = explode(' ', $group[1] ?? '');
        $tests = '';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/tests/Unit', \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $tests .= file_get_contents($file->getPathname());
        }

        $missing = [];
        foreach (self::files(self::ROOT . '/*', GLOB_ONLYDIR) as $folder) {
            $name = basename($folder);
            if (\in_array($name, ['vendor', 'node_modules', 'var', 'build', 'dist', 'artifacts', 'graphify-out'], true)) {
                continue;
            }
            if (preg_match('#[\'"]/' . preg_quote($name, '#') . '/#', $tests) === 1 && !\in_array($name, $files, true)) {
                $missing[] = $name;
            }
        }

        self::assertSame([], $missing, 'add them to files_of php in bin/check');
    }

    /**
     * @return list<string>
     */
    private static function files(string $pattern, int $flags = 0): array
    {
        $files = glob($pattern, $flags);

        return $files === false ? [] : $files;
    }
}
