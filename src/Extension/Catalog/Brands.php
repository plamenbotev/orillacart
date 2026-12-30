<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** The shop's brands, as ProductSummary::$brandIds names them. Since version 70. */
interface Brands
{
    /** @return list<BrandSummary> by path */
    public function all(): array;

    /**
     * Some of them, oldest first (by id), as Categories::slice(): at most $limit (1 to 500), after the first $offset.
     *
     * @return list<BrandSummary>
     *
     * @throws \InvalidArgumentException for an offset below 0 or a limit outside 1 to 500
     */
    public function slice(int $offset, int $limit): array;
}
