<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * One tax rate charged, over items and shipping: "VAT", "20", "16.67".
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class TaxLineView
{
    public function __construct(
        public string $name,
        public string $percent,
        public string $amount,
        public string $code = '',
    ) {}
}
