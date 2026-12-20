<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use OrillaCart\Search\Application\Dto\DocumentTerm;
use OrillaCart\Search\Application\Dto\ProductText;
use OrillaCart\Search\Application\ProductTexts;
use PHPUnit\Framework\TestCase;

/**
 * What every reader of the products' words does, the site's and the tests' alike (PLAN 1160), on a site in one
 * language: only the published products asked for that no password keeps from visitors, in the order asked; their
 * title and words as plain text, the tags' names among the words; each category with every one above it, once.
 */
abstract class ProductTextsContract extends TestCase
{
    /** Names no shop gives its terms. */
    protected const string PREFIX = 'C1160 ';

    abstract protected function productTexts(): ProductTexts;

    /** @return int the post's id */
    abstract protected function post(ProductPost $post): int;

    public function testOnlyThePublishedProductsAskedForAreDescribedInTheOrderAsked(): void
    {
        $lamp = $this->post(new ProductPost('Desk lamp'));
        $draft = $this->post(new ProductPost('Floor lamp', status: 'draft'));
        $hidden = $this->post(new ProductPost('Secret lamp', password: 'open sesame'));
        $page = $this->post(new ProductPost('About the lamps', product: false));
        $shade = $this->post(new ProductPost('Lamp shade'));
        $texts = $this->productTexts();

        $described = $texts->describe([$shade, $draft, $hidden, $page, $lamp]);

        self::assertSame([$shade, $lamp], array_keys($described), 'a draft, a product behind a password and a page are left out');
        self::assertSame(['Lamp shade', 'Desk lamp'], array_map(static fn(ProductText $text): string => $text->title, array_values($described)));
        self::assertSame([], $texts->describe([]));
    }

    public function testAProductsWordsArePlainTextAndItsCategoriesComeWithThoseAboveThem(): void
    {
        $lamp = $this->post(new ProductPost(
            'Desk lamp &amp; shade',
            excerpt: 'A small lamp.',
            content: "<p>Bright   light.</p>\n<p>Warm &amp; soft</p>",
            categories: [[self::PREFIX . 'Lamps', self::PREFIX . 'Desk lamps'], [self::PREFIX . 'Lamps', self::PREFIX . 'Floor lamps']],
            brands: [self::PREFIX . 'Lumo'],
            tags: [self::PREFIX . 'brass'],
            menuOrder: 4,
            publishedAt: '2026-09-14 08:15:00',
        ));

        $text = $this->productTexts()->describe([$lamp])[$lamp] ?? null;

        self::assertNotNull($text);
        self::assertSame('Desk lamp & shade', $text->title);
        self::assertSame('A small lamp. Bright light. Warm & soft ' . self::PREFIX . 'brass', $text->text, 'the excerpt, the content and the tags, as plain text');
        self::assertSame(4, $text->menuOrder);
        self::assertEquals(new \DateTimeImmutable('2026-09-14 08:15:00 UTC'), $text->publishedAt);
        self::assertSame([self::PREFIX . 'Desk lamps', self::PREFIX . 'Floor lamps', self::PREFIX . 'Lamps'], self::names($text->categories), 'each category and the one above it, once');
        self::assertSame([self::PREFIX . 'Lumo'], self::names($text->brands));
        self::assertSame([self::PREFIX . 'brass'], self::names($text->tags));
        self::assertCount(3, array_unique(array_map(static fn(DocumentTerm $term): int => $term->id, $text->categories)), 'each its own id');
        self::assertSame([null, []], [$text->locale, $text->translations], 'a site in one language');
    }

    /**
     * @param list<DocumentTerm> $terms
     *
     * @return list<string> their names, sorted
     */
    private static function names(array $terms): array
    {
        $names = array_map(static fn(DocumentTerm $term): string => $term->name, $terms);
        sort($names);

        return $names;
    }
}
