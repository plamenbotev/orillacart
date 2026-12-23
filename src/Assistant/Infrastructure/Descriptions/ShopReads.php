<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

/**
 * What the shop answers at one of its own addresses, as the one asking may read it.
 */
interface ShopReads
{
    /**
     * @return array<mixed>|null null where the path has no read, or the read refused
     */
    public function one(string $path, ?int $id): ?array;
}
