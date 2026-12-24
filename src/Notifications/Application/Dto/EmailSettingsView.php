<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * The email settings, with what applies when a field is left empty.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailSettingsView
{
    /**
     * @param list<string> $disabled
     * @param list<string> $kinds    every email the shop can send
     * @param list<string> $itemFields the products' fields of extensions shown under an order's items
     * @param list<EmailValueView> $itemFieldsOffered those there are to choose from
     */
    public function __construct(
        public ?string $fromName,
        public ?string $fromAddress,
        public ?string $shopAddress,
        public array $disabled,
        public string $defaultName,
        public string $defaultAddress,
        public array $kinds,
        /** Days after the order the customer is reminded to pay for it. */
        public int $reminderDays,
        /** Hours after a cart was left at checkout its customer is reminded of it. */
        public int $cartReminderHours,
        /** The code of the coupon the cart reminder offers. */
        public ?string $cartReminderCoupon,
        public array $itemFields,
        public array $itemFieldsOffered,
    ) {}
}
