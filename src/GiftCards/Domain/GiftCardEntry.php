<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\References;

/**
 * One change of a gift card's balance: spent on an order (negative), given back, or added or taken off by the shop.
 * It belongs to a card that is there: the database refuses an entry for a missing card, and refuses deleting a card
 * that has entries, since they are the record of its money (PLAN 1189). The shop never deletes a card; it switches
 * one off.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'gift_card_entries')]
#[ORM\Index(name: 'gift_card_entries_of', columns: ['card_id', 'id'])]
#[ORM\Index(name: 'gift_card_entries_of_order', columns: ['order_id'])]
class GiftCardEntry
{
    public const int MAX_NOTE_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS)]
    private string $amount;

    #[ORM\Column(length: self::MAX_NOTE_LENGTH)]
    private string $note;

    /**
     * The first line of a card just issued (PLAN 1209): its whole value, so the ledger adds up to the balance. A
     * card is saved before it, for its id. Every way a card is made (bought, made by the shop, given for a refund)
     * opens its ledger here.
     *
     * @param ?int $orderId the order it was bought with or given back from
     * @param ?int $userId  the shop manager who made it; null for the shop itself
     */
    public static function opening(GiftCard $card, string $note, \DateTimeImmutable $at, ?int $orderId = null, ?int $userId = null): self
    {
        return new self($card->id(), $card->initial(), $note, $at, $orderId, $userId);
    }

    public function __construct(
        #[ORM\Column]
        #[References('gift_cards')]
        private int $cardId,
        Money $amount,
        string $note,
        #[ORM\Column]
        private \DateTimeImmutable $at,
        /** The order it was spent on or given back from. */
        #[ORM\Column(nullable: true)]
        private ?int $orderId = null,
        /** The shop manager who made it; null for the shop itself. */
        #[ORM\Column(nullable: true)]
        private ?int $userId = null,
    ) {
        $this->amount = $amount->toFixed();
        $this->note = mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH);
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The entry has no id until it is saved.');
    }

    public function cardId(): int
    {
        return $this->cardId;
    }

    public function amount(): Money
    {
        return Money::of($this->amount);
    }

    public function note(): string
    {
        return $this->note;
    }

    public function at(): \DateTimeImmutable
    {
        return $this->at;
    }

    public function orderId(): ?int
    {
        return $this->orderId;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }
}
