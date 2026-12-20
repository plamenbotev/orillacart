<?php

declare(strict_types=1);

namespace OrillaCart\Audit\Application\Dto;

use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ProblemPage
{
    /**
     * @param list<ProblemView> $problems the latest seen first
     */
    public function __construct(
        public array $problems,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}
}
