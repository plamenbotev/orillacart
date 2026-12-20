<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Storefront\Application\ShopPagesService;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontAccountLinks;
use OrillaCart\Tests\Fixtures\Customers\AccountLinksContract;

/** The links of signing up as the site makes them, to the same contract as the tests' (RecordingAccountLinksTest). */
final class StorefrontAccountLinksTest extends AccountLinksContract
{
    protected function links(): AccountLinks
    {
        $container = new Kernel(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->container();
        $pages = $container->get(ShopPagesService::class);
        $settings = $container->get(SettingsService::class);
        $translations = $container->get(ProductTranslations::class);
        self::assertInstanceOf(ShopPagesService::class, $pages);
        self::assertInstanceOf(SettingsService::class, $settings);
        self::assertInstanceOf(ProductTranslations::class, $translations);
        $languages = new \ReflectionProperty(ProductTranslations::class, 'languages')->getValue($translations);
        self::assertInstanceOf(ContentLanguages::class, $languages);

        return new StorefrontAccountLinks($pages, new ShopLinks($pages, $settings, $translations, $languages));
    }
}
