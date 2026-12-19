<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * What a refund the order recorded gave back in tax, in all and by rate.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class RefundedView
{
    /**
     * @param list<TaxLineView> $taxes
     */
    public function __construct(
        public string $tax,
        public array $taxes,
    ) {}
}
