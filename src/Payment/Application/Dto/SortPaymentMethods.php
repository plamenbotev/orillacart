<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SortPaymentMethods
{
    /**
     * @param list<string> $gateways the ways to pay in the order checkout shows them; those left out follow, as they are
     */
    public function __construct(
        #[Assert\Count(min: 1, max: 100)]
        #[Assert\Unique]
        #[Assert\All([new Assert\Regex('/^[a-z][a-z0-9_]{0,39}$/D')])]
        public array $gateways,
    ) {}
}
