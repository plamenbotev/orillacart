<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/** Someone's sign-up for the shop's newsletter, as it stands (API 60). */
final readonly class Subscription
{
    public function __construct(
        /** The same for as long as the sign-up is kept, also when they change their email address. */
        public int $id,
        /** In lowercase. */
        public string $email,
        public string $firstName,
        public string $lastName,
        /** The account they signed up with; null for a guest. */
        public ?int $customerId,
        /** Whether they may be written to: signed up, confirmed where the shop asks for it, and not left. */
        public bool $subscribed,
        public \DateTimeImmutable $signedUpAt,
    ) {}
}
