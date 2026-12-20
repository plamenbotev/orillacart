<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Ordering\Application\Dto\RefundLine;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Query: what refunding these items, and the shipping, would give back.
 */
final readonly class RefundWorthQuery
{
    /**
     * @param list<RefundLine> $lines    the items, and any charge the shop sets by hand; the charges for the items
     *                                   (a deposit for the bottles) are added
     * @param bool             $shipping whether the shipping goes back too
     */
    public function __construct(
        #[Assert\Valid]
        #[Assert\Count(max: 500)]
        public array $lines = [],
        public bool $shipping = false,
    ) {}
}
