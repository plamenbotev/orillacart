<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Registry;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\ProductMockups;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/** The product mockups against the shop's own listing: a script that reads the one reads the other (design 93). */
final class ProductMockupsTest extends RestTestCase
{
    public function testAMockupIsShapedAsTheShopsProductIs(): void
    {
        $this->actAs('administrator');
        $writing = self::kernel()->container()->get(AddOnProductWriting::class);
        self::assertInstanceOf(AddOnProductWriting::class, $writing);
        $id = $writing->create(new ProductDraft(name: 'A real mugshot', price: '3.00', stockMode: 'always_available'))->id;
        $writing->publish($id);
        try {
            $runner = self::kernel()->container()->get(JobRunner::class);
            self::assertInstanceOf(JobRunner::class, $runner);
            while ($runner->work(['search'], 100, 'test')->count() > 0);
            $registry = OnTheSite::get(Registry::class);
            self::assertInstanceOf(Registry::class, $registry);
            $mockups = OnTheSite::get(ProductMockups::class);
            self::assertInstanceOf(ProductMockups::class, $mockups);
            $real = Values::catalogPage($registry->catalog()->list(new CatalogQuery(words: 'mugshot', facets: true)));
            $made = Values::catalogPage($mockups->list(new CatalogQuery(facets: true)));

            self::assertSame(array_keys($real), array_keys($made));
            self::assertSame(self::kinds($real['products']), self::kinds($made['products']));
            self::assertSame(array_column((array) $real['sorts'], 'id'), array_column((array) $made['sorts'], 'id'), 'the same sorts');
            $found = $registry->products()->find($id);
            $mockup = $mockups->find(ProductMockups::FIRST);
            self::assertNotNull($found);
            self::assertNotNull($mockup);
            self::assertSame(array_map(get_debug_type(...), array_diff_key(Values::product($found), ['available' => 1, 'sku' => 1])), array_map(get_debug_type(...), array_diff_key(Values::product($mockup), ['available' => 1, 'sku' => 1])));
            $picture = \is_array($made['products']) && \is_array($made['products'][0]) && \is_array($made['products'][0]['image']) ? $made['products'][0]['image']['url'] : null;
            self::assertIsString($picture);
            self::assertFileExists(WP_PLUGIN_DIR . str_replace(plugins_url(), '', $picture), 'the picture is one the plugin comes with');
        } finally {
            wp_delete_post($id, true);
        }
    }

    /** @return array<string, string> what each value of the first product is, but those that may be null */
    private static function kinds(mixed $products): array
    {
        self::assertIsArray($products);
        self::assertIsArray($products[0] ?? null);
        $kinds = [];
        foreach ($products[0] as $name => $value) {
            $kinds[(string) $name] = \in_array($name, ['image', 'regular_price', 'highest_price'], true) ? 'may be null' : get_debug_type($value);
        }

        return $kinds;
    }
}
