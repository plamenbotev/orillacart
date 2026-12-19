<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Application\Dto;

use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class CustomerGroupView
{
    public function __construct(
        public int $id,
        public string $name,
        public int $members,
    ) {}
}
