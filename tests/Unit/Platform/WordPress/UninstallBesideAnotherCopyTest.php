<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\WordPress\Plugin;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** WordPress deletes a plugin in a request that has the active ones loaded: here, the shop from another folder. */
final class UninstallBesideAnotherCopyTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/orillacart-copy-' . bin2hex(random_bytes(6));
        mkdir($this->folder . '/vendor', recursive: true);
        copy(\dirname(__DIR__, 4) . '/uninstall.php', $this->folder . '/uninstall.php');
        file_put_contents($this->folder . '/vendor/autoload.php', '<?php throw new LogicException("The libraries of the deleted copy were loaded.");');
    }

    protected function tearDown(): void
    {
        unlink($this->folder . '/vendor/autoload.php');
        unlink($this->folder . '/uninstall.php');
        rmdir($this->folder . '/vendor');
        rmdir($this->folder);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testACopyDeletedBesideTheRunningShopLeavesTheShopAlone(): void
    {
        self::assertTrue(class_exists(Plugin::class));
        \define('WP_UNINSTALL_PLUGIN', 'orillacart-old/orillacart.php');

        // Neither the libraries a second time, which ends the request, nor the uninstall, which is the running shop's.
        self::assertNull(self::uninstall($this->folder));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheOnlyCopyIsUninstalled(): void
    {
        \define('WP_UNINSTALL_PLUGIN', 'orillacart/orillacart.php');
        self::assertFalse(class_exists(Plugin::class, false), 'no shop runs in this request');

        $this->expectException(\LogicException::class);
        self::uninstall($this->folder);
    }

    private static function uninstall(string $folder): mixed
    {
        return (static fn(string $file): mixed => include $file)($folder . '/uninstall.php');
    }
}
