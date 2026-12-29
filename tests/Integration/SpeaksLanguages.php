<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Shared\I18n\ContentLanguages;
use Psr\Container\ContainerInterface;

/** A container's shop in the languages a test names, as Polylang or WPML would answer. */
trait SpeaksLanguages
{
    /** Every service of the container holds the same one. */
    private static function contentLanguages(ContainerInterface $container): WordPressContentLanguages
    {
        $translations = $container->get(ProductTranslations::class);
        self::assertInstanceOf(ProductTranslations::class, $translations);
        $content = new \ReflectionProperty(ProductTranslations::class, 'languages')->getValue($translations);
        self::assertInstanceOf(WordPressContentLanguages::class, $content);

        return $content;
    }

    /** @return \Closure(): void gives the shop its own languages again */
    private static function speak(ContainerInterface $container, ContentLanguages $languages): \Closure
    {
        $content = self::contentLanguages($container);
        $plugin = new \ReflectionProperty(WordPressContentLanguages::class, 'plugin');
        $was = $plugin->getValue($content);
        $plugin->setValue($content, $languages);

        return static function () use ($plugin, $content, $was): void {
            $plugin->setValue($content, $was);
        };
    }
}
