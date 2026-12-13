<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application;

use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

/**
 * What an order's gift cards and store credit paid, gave back when it closed, and would pay again. Ordering asks
 * before it opens a closed order for money that came late (GivenBackOnClosing): a card spent elsewhere since would leave
 * the order paid in part.
 */
final readonly class CardsOfClosedOrders implements GivenBackOnClosing
{
    public function __construct(private GiftCardRepository $cards, private ClockInterface $clock) {}

    /**
     * Whether each card that paid the closed order, and got it back, still has what it gave back and can still pay:
     * not switched off or expired since. The cards locked, for the opening that follows.
     */
    public function refusal(int $orderId): ?string
    {
        foreach ($this->net($orderId) as $cardId => ['net' => $net, 'spent' => $spent]) {
            if (!$net->isZero() || $spent->isZero()) {
                continue;
            }
            $card = $this->cards->find($cardId, true);
            if ($card === null || !$card->isActive() || ($card->expiresAt() !== null && $this->clock->now() >= $card->expiresAt())) {
                return 'a gift card or the store credit that paid part of it was switched off or expired since';
            }
            if ($card->balance()->compare($spent) < 0) {
                return 'the gift cards or the store credit that paid part of it were spent since';
            }
        }

        return null;
    }

    /**
     * What the order's entries come to for each card, and what the card was last given back of it: what it pays
     * again when the order opens again. Not what it paid at first: an order opened again with the card short, and
     * closed again, gave back the less it paid then.
     *
     * @return array<int, array{net: Money, spent: Money}>
     */
    public function net(int $orderId): array
    {
        $net = [];
        foreach ($this->cards->entriesOfOrder($orderId) as $entry) {
            $net[$entry->cardId()] ??= ['net' => Money::zero(), 'spent' => Money::zero()];
            $net[$entry->cardId()]['net'] = $net[$entry->cardId()]['net']->add($entry->amount());
            if (!$entry->amount()->isNegative() && !$entry->amount()->isZero()) {
                $net[$entry->cardId()]['spent'] = $entry->amount();
            }
        }

        return $net;
    }
}
