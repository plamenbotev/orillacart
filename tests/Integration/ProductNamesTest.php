<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. A product's name is read as stored (F40, PLAN 1101): outside the admin, WordPress's title
 * shows a private product as "Private: Lamp", and exports and new variations' names kept it.
 */
final class ProductNamesTest extends TestCase
{
    private int $product = 0;

    protected function tearDown(): void
    {
        wp_delete_post($this->product, true);
    }

    public function testAPrivateProductsNameHasNoPrefix(): void
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_status' => 'private', 'post_title' => 'Lamp & shade'], true);
        self::assertIsInt($id);
        $this->product = $id;

        self::assertFalse(is_admin());
        self::assertSame('Lamp & shade', new WordPressProductContent(new WordPressContentLanguages())->name($id));
    }
}
