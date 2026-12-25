<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Application\Host\MadeInTheTest;
use OrillaCartExtensions\Packages\Application\MainFile;
use OrillaCartExtensions\Packages\Application\ProductMockups;

/** The shop as an extension's test finds it, with the product mockups. */
final class ShopInTests
{
    public static function with(): MadeInTheTest
    {
        return new MadeInTheTest(self::mockups());
    }

    public static function mockups(): ProductMockups
    {
        return new ProductMockups(new class implements MainFile {
            public function file(): string
            {
                return '/plugins/orillacart-extensions/orillacart-extensions.php';
            }

            public function address(string $path): string
            {
                return 'https://shop.test/plugins/orillacart-extensions/' . $path;
            }
        });
    }
}
