<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

use OrillaCart\Shared\Domain\Money;

/**
 * Everything checkout settled for an order: who, what, how it ships and is paid, and the total, which is what its
 * lines (items, shipping and fees) come to with their adjustments and taxes.
 */
final readonly class OrderDraft
{
    /**
     * @param list<LineDraft>   $lines  the items, then the shipping and the fees
     * @param list<FieldAnswer> $fields answers to add-ons' checkout fields
     * @param array{reason: string, certificate: string}|null $taxExemption the customer's exemption that covered it
     */
    public function __construct(
        public ?int $customerId,
        public string $email,
        public Address $billing,
        public ?Address $shippingAddress,
        public array $lines,
        public ?ShippingChoice $shipping,
        public Money $total,
        public string $currency,
        public ?string $paymentGateway,
        public string $paymentName,
        public string $paymentNote,
        public string $note,
        public \DateTimeImmutable $placedAt,
        public array $fields = [],
        public bool $pricesIncludeTax = false,
        public ?string $vatNumber = null,
        public bool $reverseCharge = false,
        public ?string $locale = null,
        public ?DeliveryChoice $delivery = null,
        public ?array $taxExemption = null,
        /** The tax service that worked out its taxes, by its id; null for the shop's own rates. */
        public ?string $taxProvider = null,
        public ?string $importScheme = null,
        public ?string $importNumber = null,
        public ?string $shopCurrency = null,
        public ?string $exchangeRate = null,
        public ?string $buyerReference = null,
        /** The way to pay in the shop's own language, where the shopper's differs (design 51). */
        public ?string $shopPaymentName = null,
        /**
         * The answers' questions and choices in the shop's own language, by field id, where the shopper's differ.
         *
         * @var array<string, array{label: string, answer: string}>
         */
        public array $shopFields = [],
        /** The customer asked for its downloads at once, and accepted that they lose the right to withdraw from one they start. */
        public bool $downloadsNow = false,
        /** Its goods cross a customs border and no scheme took the tax: import VAT and duties may be due on delivery. */
        public bool $importCharges = false,
    ) {}
}
