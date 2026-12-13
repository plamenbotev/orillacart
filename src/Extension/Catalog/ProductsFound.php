<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** One page of the products a search found, and whether there are more after it (API 32). */
final readonly class ProductsFound
{
    /**
     * @param list<ProductSummary> $products
     * @param bool                 $more     another page follows; a page may hold fewer than was asked for and still have one
     */
    public function __construct(
        public array $products,
        public bool $more,
    ) {}
}
