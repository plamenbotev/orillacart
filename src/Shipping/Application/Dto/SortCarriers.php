<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SortCarriers
{
    /**
     * @param list<int> $carrierIds the carriers in the order checkout shows them; those left out follow, as they are
     */
    public function __construct(
        #[Assert\Count(min: 1, max: 500)]
        #[Assert\Unique]
        #[Assert\All([new Assert\Positive()])]
        public array $carrierIds,
    ) {}
}
