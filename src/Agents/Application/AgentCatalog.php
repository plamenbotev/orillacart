<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * The shop's products in UCP's shape, as shoppers find them: priced as a visitor sees them, or, for a buyer who
 * linked their account (design 76), as that customer does.
 */
interface AgentCatalog
{
    /**
     * @param list<string> $categories category names or ids, any of them
     * @param bool         $inStock    only what can be bought now
     * @param list<string> $brands     brand names or ids, any of them
     * @param array<string, list<string>> $options the shop's own filters, by the name shoppers see (or the name
     *                                             a product's options carry), each with the values wanted, any of them
     *
     * @return array{products: list<array<string, mixed>>, pagination: array{has_next_page: bool, cursor?: string, total_count: int}}
     */
    public function search(?string $query, array $categories, ?int $priceMin, ?int $priceMax, ?string $cursor, int $limit, ?int $customer = null, bool $inStock = false, array $brands = [], array $options = []): array;

    /**
     * @param list<string> $ids products' or variants' ids, as search gives them
     *
     * @return list<array<string, mixed>>
     */
    public function lookup(array $ids, ?int $customer = null): array;
}
