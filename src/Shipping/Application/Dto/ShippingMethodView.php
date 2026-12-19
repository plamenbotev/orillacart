<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application\Dto;

use OrillaCart\Extension\Setting;
use OrillaCart\Shared\Security\Shows;

/**
 * A shipping method an add-on brings, as the carrier screen offers it.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ShippingMethodView
{
    /**
     * @param list<Setting> $fields
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $fields,
        /** Whether its settings can be tried at the courier: the "Test" button. */
        public bool $testable = false,
    ) {}
}
