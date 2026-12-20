<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\GiftCards\Application\GiftCardPayments;
use OrillaCart\GiftCards\Application\GiftCardProducts;

/**
 * What gift cards and store credit pay of an order at checkout.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class GiftCardPlans
{
    public function __construct(
        private GiftCardPayments $giftCards,
        private GiftCardProducts $giftCardProducts,
    ) {}

    /**
     * What the cart's gift card codes and store credit pay of the order priced so, as the summary shows it and the
     * order is placed with: none of it for items gift cards may not pay for.
     *
     * @param Priced $priced
     */
    public function plan(CartContents $contents, ?int $customerId, array $priced, string $currency): GiftCardPlan
    {
        return $this->giftCards->plan($contents->giftCards, $customerId, $contents->useStoreCredit, $priced['bill']->total(), $currency, $this->giftCardProducts->refusesCards(array_map(static fn(array $line): int => $line['quote']->productId, $priced['lines'])));
    }
}
