<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * A declaration as it was sent, and when. Only what the consumer typed: whether an order has this number and email is
 * not said here, but in the email that follows.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class SentWithdrawalView
{
    public function __construct(
        public int $number,
        public string $name,
        public string $confirmationEmail,
        public ?string $part,
        public string $declaredAt,
    ) {}
}
