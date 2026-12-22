<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform;

use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use PHPUnit\Framework\TestCase;

/** Where prepared programs are kept: closed to the web, and never a folder every user of the server may write to. */
final class PreparedFolderTest extends TestCase
{
    private string $cache;

    protected function setUp(): void
    {
        $this->cache = sys_get_temp_dir() . '/orillacart-prepared-' . bin2hex(random_bytes(6));
        mkdir($this->cache, 0o755);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->cache, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->cache);
    }

    public function testEachBuildHasItsFolderAndTheWebIsShutOut(): void
    {
        $folder = $this->folder()->path();
        self::assertNotNull($folder);
        self::assertSame($this->cache . '/orillacart-extensions/' . new OwnPlugin()->build(), $folder);
        self::assertDirectoryIsWritable($folder);
        self::assertSame([], array_diff(['.htaccess', 'index.php', 'web.config'], self::in($this->cache . '/orillacart-extensions')));
        self::assertStringContainsString('denied', (string) file_get_contents($this->cache . '/orillacart-extensions/.htaccess'));
    }

    public function testAFolderEveryUserMayWriteToIsNotUsed(): void
    {
        $folder = (string) $this->folder()->path();
        foreach ([$folder, \dirname($folder), $this->cache] as $open) {
            chmod($open, 0o777);
            $trusted = [$this->folder()->path()];
            chmod($open, 0o755);
            self::assertSame([null, $folder], [...$trusted, $this->folder()->path()], $open);
        }
        // Where others can change only their own files, as in /tmp, the plugin's folder is its own: but not in the folder itself.
        chmod($this->cache, 0o1777);
        self::assertSame($folder, $this->folder()->path());
        chmod(\dirname($folder), 0o1777);
        self::assertNull($this->folder()->path());
    }

    public function testAnotherBuildsProgramsAreClearedAndThenEverything(): void
    {
        $folder = (string) $this->folder()->path();
        $outside = $this->cache . '/outside';
        mkdir($outside);
        file_put_contents($outside . '/kept', '');
        symlink($outside, \dirname($folder) . '/link');
        mkdir(\dirname($folder) . '/1.0');
        file_put_contents(\dirname($folder) . '/1.0/old.json', '{}');
        file_put_contents($folder . '/new.json', '{}');

        $this->folder()->clearOld();
        self::assertDirectoryDoesNotExist(\dirname($folder) . '/1.0');
        self::assertFileExists($folder . '/new.json');
        self::assertFileExists($outside . '/kept', 'what a link leads to is not the plugin\'s');

        unlink(\dirname($folder) . '/link');
        $this->folder()->clear();
        self::assertSame(['outside'], self::in($this->cache));
    }

    private function folder(): PreparedFolder
    {
        return new PreparedFolder(new OwnPlugin(), $this->cache);
    }

    /** @return list<string> */
    private static function in(string $folder): array
    {
        $found = scandir($folder);
        self::assertIsArray($found);

        return array_values(array_diff($found, ['.', '..']));
    }
}
