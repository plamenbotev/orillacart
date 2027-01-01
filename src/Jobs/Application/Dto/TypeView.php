<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A job type as it is now.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class TypeView
{
    public function __construct(
        public string $type,
        public string $queue,
        public int $due,
        public int $running,
        public int $retrying,
        public int $later,
        public int $failed,
    ) {}
}
