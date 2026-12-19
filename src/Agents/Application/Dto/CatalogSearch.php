<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

/**
 * What a shopper's agent searches the catalogue for (UCP's catalog search): words, the filters UCP names, the
 * shop's own filters, and the page.
 */
final readonly class CatalogSearch
{
    /**
     * @param list<string>                $categories category names or ids, any of them
     * @param int|null                    $priceMin   in minor units of the shopper's currency
     * @param int|null                    $priceMax   in minor units of the shopper's currency
     * @param string|null                 $cursor     the page a former answer pointed to
     * @param bool                        $inStock    only what can be bought now
     * @param list<string>                $brands     brand names or ids, any of them
     * @param array<string, list<string>> $options    the shop's own filters, by the name shoppers see (or the name
     *                                                a product's options carry), each with the values wanted, any of them
     */
    public function __construct(
        public ?string $query = null,
        public array $categories = [],
        public ?int $priceMin = null,
        public ?int $priceMax = null,
        public ?string $cursor = null,
        public int $limit = 10,
        public bool $inStock = false,
        public array $brands = [],
        public array $options = [],
    ) {}
}
