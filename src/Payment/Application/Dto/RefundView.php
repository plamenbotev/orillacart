<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

#[Shows(Capability::VIEW_ORDERS)]
final readonly class RefundView
{
    /**
     * @param 'provider'|'manual'|'external'|'store_credit' $method
     * @param 'pending'|'accepted'|'done'|'failed'      $status
     * @param list<array{line: int, quantity: int}> $lines
     */
    public function __construct(
        public int $id,
        public string $method,
        public string $status,
        public string $amount,
        public string $currency,
        public array $lines,
        public bool $shipping,
        public bool $restock,
        public string $reason,
        public ?string $providerReference,
        public ?string $error,
        public string $createdAt,
        public ?string $settledAt,
        /** The tax inside the amount. */
        public string $tax = '0',
        /** @var list<array{name: string, percent: string, amount: string, code?: string}> */
        public array $taxes = [],
        /** Whether it gave back a second payment the order did not need: the order is as it was (PLAN 1124). */
        public bool $surplus = false,
        /** What of the items' worth a refund made outside a return kept back for the coupons they no longer earn. */
        public string $couponsTaken = '0',
    ) {}

    /** @param bool $surplus whether it gives back a payment that did not pay the order (PaymentThatPaid) */
    public static function fromRefund(Refund $refund, bool $surplus = false): self
    {
        $lines = [];
        foreach ($refund->quantities() as $line => $quantity) {
            $lines[] = ['line' => $line, 'quantity' => $quantity];
        }

        return new self(
            $refund->id(),
            $refund->method()->value,
            $refund->status()->value,
            (string) $refund->amount(),
            $refund->currency(),
            $lines,
            $refund->coversShipping(),
            $refund->restocks(),
            $refund->reason(),
            $refund->providerReference(),
            $refund->error(),
            $refund->createdAt()->format(\DATE_ATOM),
            $refund->settledAt()?->format(\DATE_ATOM),
            (string) $refund->tax(),
            $refund->taxes(),
            $surplus,
            (string) $refund->couponsTaken(),
        );
    }
}
