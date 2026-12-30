<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** A brand of the shop's. Since version 70. */
final readonly class BrandSummary
{
    /** @param string $path its name after its parents', where a brand has some: "Lumen > Lumen Kids" */
    public function __construct(
        public int $id,
        public string $name,
        public int $parentId,
        public string $path,
        public int $products,
    ) {}
}
