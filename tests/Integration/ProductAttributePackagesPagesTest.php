<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductAttributePackages;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Infrastructure\Doctrine\DoctrineProductRepository;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductContent;
use OrillaCart\Platform\WordPress\Languages\OneLanguage;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Translations\PagesItsIdsContract;
use OrillaCart\Translations\Application\PagesItsIds;

/**
 * The catalogue's products a page at a time, from MySQL, to the same contract as the tests' source (ManyObjectsTest).
 * The run's products have ids of their own block, with no post.
 */
final class ProductAttributePackagesPagesTest extends PagesItsIdsContract
{
    use ContractInMySql;

    private int $first;

    protected function setUp(): void
    {
        $this->first = random_int(20_000_000, 21_000_000) * 100;
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function pages(): PagesItsIds
    {
        return new ProductAttributePackages(new DoctrineProductRepository($this->entities()), new WordPressProductContent(new OneLanguage()));
    }

    protected function objects(int $count): array
    {
        $ids = range($this->first + 1, $this->first + $count);
        $products = new DoctrineProductRepository($this->entities());
        // Made in no order of their ids.
        foreach (array_reverse($ids) as $id) {
            $product = new Product($id, new ProductDetails(ProductType::Physical, new Pricing(Money::of('10'))));
            $this->inTransaction(static fn() => $products->save($product));
        }
        $this->forget();

        return $ids;
    }

    private function clean(): void
    {
        $this->deleteOwn('products', 'id BETWEEN %d AND %d', $this->first, $this->first + 99);
    }
}
