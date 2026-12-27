<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

/** A form the customer's browser posts to a payment provider: where, and its fields in order. */
final readonly class PaymentForm
{
    /** @param array<string, string> $fields */
    public function __construct(
        public string $action,
        public array $fields,
    ) {}
}
