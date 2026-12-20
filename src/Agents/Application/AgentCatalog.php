<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\CatalogSearch;

/**
 * The shop's products in UCP's shape, as shoppers find them: priced as a visitor sees them, or, for a buyer who
 * linked their account (design 76), as that customer does.
 */
interface AgentCatalog
{
    /**
     * @param int|null $customer the linked buyer's account, whose prices they see
     *
     * @return array{products: list<array<string, mixed>>, pagination: array{has_next_page: bool, cursor?: string, total_count: int}, messages?: list<array<string, string>>}
     *                messages: what the agent is told of products the buyer orders with choices (PLAN 1021)
     */
    public function search(CatalogSearch $search, ?int $customer = null): array;

    /**
     * @param list<string> $ids products' or variants' ids, as search gives them
     *
     * @return array{products: list<array<string, mixed>>, messages?: list<array<string, string>>}
     */
    public function lookup(array $ids, ?int $customer = null): array;
}
