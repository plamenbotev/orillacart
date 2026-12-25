<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionCaptures;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionFailureMail;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionShopperValues;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\WordPress\OwnLifecycle;
use PHPUnit\Framework\TestCase;

/** uninstall.php runs without the plugin's classes, so it writes the names of what it deletes itself. */
final class UninstallTest extends TestCase
{
    public function testItDeletesTheOptionsThePluginKeepsBesideItsTables(): void
    {
        $file = (string) file_get_contents(new OwnPlugin()->path('uninstall.php'));

        foreach ([OwnLifecycle::BUILD_OPTION, OptionRunningExtensions::OPTION, OptionRunningExtensions::MARK, OptionCaptures::OPTION, OptionShopperValues::OPTION, OptionFailureMail::OPTION] as $option) {
            self::assertStringContainsString("'{$option}'", $file);
        }
    }
}
