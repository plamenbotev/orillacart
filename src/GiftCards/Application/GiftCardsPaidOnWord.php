<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application;

use OrillaCart\Ordering\Application\PaidOnWord;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;

/**
 * A paid order with a gift card in it makes the card, money anyone may spend. So it is recorded as paid without a
 * provider only on the word of staff who may give the shop's money back (design 78), never on an add-on's or a
 * courier's.
 */
final readonly class GiftCardsPaidOnWord implements PaidOnWord
{
    public function __construct(private GiftCardProducts $giftCards, private Authorization $authorization) {}

    public function refusal(array $productIds, ?int $userId): ?string
    {
        if (array_intersect($productIds, $this->giftCards->ids()) === []) {
            return null;
        }
        if ($userId === null) {
            return 'An order with a gift card in it is not placed as paid: its customer pays it, or the shop marks it paid.';
        }

        return $this->authorization->isGranted(Capability::REFUNDS)
            ? null
            : 'This order holds a gift card, which is money once the order is paid: only staff who may give refunds can record it as paid.';
    }
}
