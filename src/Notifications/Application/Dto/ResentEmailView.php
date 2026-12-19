<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Security\Shows;

/**
 * An order's email the shop asked to send again: whether it went, and when it did not, why and what to do.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ResentEmailView
{
    public function __construct(
        public bool $sent,
        public ?Text $reason = null,
    ) {}
}
