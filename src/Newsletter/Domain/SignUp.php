<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Domain;

/**
 * Someone ticking the newsletter's box: who, the words the box had, where and when, and whether the shop asks them
 * to confirm it from the email first.
 */
final readonly class SignUp
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $consent,
        public SignUpSource $source,
        public \DateTimeImmutable $at,
        public ?int $customerId,
        /** Whether it waits for its owner to confirm it from the email. */
        public bool $confirm,
    ) {}
}
