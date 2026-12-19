<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * An invoice or credit note of an order, with the address of its printable page.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class InvoiceView
{
    public function __construct(
        public string $number,
        /** invoice or credit_note */
        public string $kind,
        public string $amount,
        public string $currency,
        public string $issuedAt,
        public string $url,
        /** The same document as an e-invoice, when the shop makes them. */
        public ?string $xmlUrl = null,
    ) {}
}
