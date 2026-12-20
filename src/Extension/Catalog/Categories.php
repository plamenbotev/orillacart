<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** The shop's product categories (API 26). */
interface Categories
{
    /** @return list<CategorySummary> by path */
    public function all(): array;

    /**
     * Some of the categories, oldest first (by id): at most $limit (1 to 500), after the first $offset (API 38). A
     * part shorter than $limit is the last; read the categories of a large shop this way, a part at a time.
     *
     * @return list<CategorySummary>
     *
     * @throws \InvalidArgumentException for an offset below 0 or a limit outside 1 to 500
     */
    public function slice(int $offset, int $limit): array;

    /**
     * The category the path names, made with its parents where missing: "Lighting > Desk lamps".
     *
     * @throws \InvalidArgumentException for an empty path
     */
    public function ensure(string $path): int;
}
