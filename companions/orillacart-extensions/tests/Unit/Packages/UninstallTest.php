<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Infrastructure\WordPress\OptionCaptures;
use OrillaCart\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCart\Platform\OwnPlugin;
use OrillaCart\Platform\WordPress\OwnLifecycle;
use PHPUnit\Framework\TestCase;

/** uninstall.php runs without the plugin's classes, so it writes the names of what it deletes itself. */
final class UninstallTest extends TestCase
{
    public function testItDeletesTheOptionsThePluginKeepsBesideItsTables(): void
    {
        $file = (string) file_get_contents(new OwnPlugin()->path('uninstall.php'));

        foreach ([OwnLifecycle::BUILD_OPTION, OptionRunningExtensions::OPTION, OptionRunningExtensions::MARK, OptionCaptures::OPTION] as $option) {
            self::assertStringContainsString("'{$option}'", $file);
        }
    }
}
