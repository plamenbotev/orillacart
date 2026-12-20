<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Items of an order line a refund covers.
 */
final readonly class RefundLine
{
    /**
     * @param int $line     the line's position, from 0
     * @param int $quantity how many of its items; 0 for a charge the shop keeps back whole (a deposit), which left
     *                      out would go back with its items (ItemRefunds, PLAN 1158). An order refuses 0 of a line
     *                      refunded or restocked: whoever names it first decides what it means.
     */
    public function __construct(
        #[Assert\PositiveOrZero]
        public int $line,
        #[Assert\PositiveOrZero]
        public int $quantity,
    ) {}
}
