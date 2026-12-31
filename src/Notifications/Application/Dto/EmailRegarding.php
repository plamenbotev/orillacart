<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

/**
 * What an email is about and where an answer to it goes, besides its reader: the order it is of (which the mail log
 * names it by), the address a reply goes to.
 */
final readonly class EmailRegarding
{
    private function __construct(
        public ?int $orderNumber,
        public ?string $replyTo,
        public ?SubscriberMail $subscribers = null,
    ) {}

    /** An order's email; a reply goes to $replyTo when given (the customer, for the shop's own copy). */
    public static function order(int $number, ?string $replyTo = null): self
    {
        return new self($number, $replyTo);
    }

    /** An email of no order whose replies go to $replyTo; null for the shop's address as usual. */
    public static function replyTo(?string $replyTo, ?SubscriberMail $subscribers = null): self
    {
        return new self(null, $replyTo, $subscribers);
    }
}
