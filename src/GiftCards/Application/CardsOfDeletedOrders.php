<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application;

use OrillaCart\GiftCards\Domain\GiftCardEntry;
use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\GiftCards\Domain\GiftCardRuleViolation;
use OrillaCart\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

/**
 * An order deleted for good takes back what it left on gift cards and store credit. Only a test order (design 62)
 * gets there with a refund, and one refunded as credit before that was refused put money on a card that nothing
 * paid for. A card that no longer has it keeps the order: the customer spent it, and the shop settles that by hand.
 */
final readonly class CardsOfDeletedOrders
{
    public function __construct(private GiftCardRepository $cards, private ClockInterface $clock) {}

    /**
     * @throws GiftCardRuleViolation when a card spent what the order gave it
     */
    public function takeBack(int $orderId): void
    {
        $net = [];
        foreach ($this->cards->entriesOfOrder($orderId) as $entry) {
            $net[$entry->cardId()] = ($net[$entry->cardId()] ?? Money::zero())->add($entry->amount());
        }
        foreach ($net as $cardId => $given) {
            if ($given->isNegative() || $given->isZero()) {
                continue;
            }
            $card = $this->cards->find($cardId, true);
            if ($card === null) {
                continue;
            }
            if ($card->balance()->compare($given) < 0) {
                throw new GiftCardRuleViolation('Order #%1$d gave %2$s %3$s as store credit or a gift card, and it was spent since: the order stays until you settle it with the customer.', 'orillacart_order_credit_spent', values: [$orderId, (string) $given, $card->currency()]);
            }
            $back = Money::zero()->subtract($given);
            $card->credit($back);
            $this->cards->save($card);
            $this->cards->add(new GiftCardEntry($card->id(), $back, \sprintf('Taken back: test order #%d was removed', $orderId), $this->clock->now()));
        }
    }
}
