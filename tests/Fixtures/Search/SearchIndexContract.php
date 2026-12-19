<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use OrillaCart\Search\Application\Dto\DocumentVariant;
use OrillaCart\Search\Application\Dto\SearchDocument;
use OrillaCart\Search\Application\SearchIndex;
use PHPUnit\Framework\TestCase;

/**
 * What every search index does, the shop's engines and the tests' alike (design 79, PLAN 1068): a product's
 * document is put whole and replaces the one it had, a removed product leaves, and nothing given changes nothing.
 */
abstract class SearchIndexContract extends TestCase
{
    /** Ids no shop's product has: the real index keeps the site's own beside them. */
    protected const int LAMP = 990_001;
    protected const int BOOK = 990_002;

    abstract protected function index(): SearchIndex;

    public function testAProductsDocumentIsPutWholeAndReplacesTheOneItHad(): void
    {
        $index = $this->index();
        $index->put([self::document(self::LAMP, 'Lamp'), self::document(self::BOOK, 'Book')]);
        $index->put([self::document(self::LAMP, 'Brass lamp')]);

        self::assertSame([1, 1], [self::times(self::LAMP, $index->productIds()), self::times(self::BOOK, $index->productIds())], 'one document a product, the newer');
    }

    public function testARemovedProductLeavesAndNothingGivenChangesNothing(): void
    {
        $index = $this->index();
        $index->put([self::document(self::LAMP, 'Lamp'), self::document(self::BOOK, 'Book')]);
        $index->put([]);
        $index->remove([]);
        self::assertSame([1, 1], [self::times(self::LAMP, $index->productIds()), self::times(self::BOOK, $index->productIds())]);

        $index->remove([self::LAMP]);

        self::assertSame([0, 1], [self::times(self::LAMP, $index->productIds()), self::times(self::BOOK, $index->productIds())]);
    }

    protected static function document(int $productId, string $title): SearchDocument
    {
        return new SearchDocument($productId, $title, "{$title} for reading.", ["SKU-{$productId}"], [], [], [], [new DocumentVariant($productId, '30.00', true)], false, false, 0, new \DateTimeImmutable('2026-10-01 10:00:00'));
    }

    /** @param list<int> $ids */
    private static function times(int $id, array $ids): int
    {
        return \count(array_keys($ids, $id, true));
    }
}
