<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A test email: where it went, and whether the mail system took it.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class TestEmailView
{
    public function __construct(
        public string $to,
        public bool $sent,
    ) {}
}
