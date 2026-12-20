<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\GiftCards;

use OrillaCart\GiftCards\Domain\GiftCard;
use OrillaCart\GiftCards\Domain\GiftCardCode;
use OrillaCart\GiftCards\Domain\GiftCardEntry;
use OrillaCart\GiftCards\Domain\GiftCardKind;
use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryGiftCards implements GiftCardRepository
{
    /** @var array<int, GiftCard> */
    public array $cards = [];

    /** @var list<GiftCardEntry> */
    public array $entries = [];

    /** @var (\Closure(): void)|null what another request does just before the next store credit is made */
    public ?\Closure $beforeStoreCredit = null;

    private int $nextId = 1;
    private int $nextEntry = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id, bool $lock = false): ?GiftCard
    {
        $this->locking($lock);

        return $this->cards[$id] ?? null;
    }

    public function withCode(GiftCardCode $code, bool $lock = false): ?GiftCard
    {
        $this->locking($lock);
        $hash = new \ReflectionProperty(GiftCard::class, 'codeHash');

        return array_find($this->cards, static fn(GiftCard $card): bool => $hash->getValue($card) === $code->hash());
    }

    public function storeCreditOf(int $customerId, bool $lock = false): ?GiftCard
    {
        $this->locking($lock);

        return array_find($this->cards, static fn(GiftCard $card): bool => $card->kind() === GiftCardKind::StoreCredit && $card->customerId() === $customerId);
    }

    public function storeCreditFor(int $customerId, string $currency, \DateTimeImmutable $now): GiftCard
    {
        $this->locking(true);
        $this->concurrently();

        return $this->storeCreditOf($customerId) ?? $this->made(GiftCard::storeCredit($customerId, $currency, $now));
    }

    public function page(string $search, int $page, int $perPage): array
    {
        // As the real store searches: a part of the recipient's address or name as LIKE finds it, or the code's end
        // however the code was typed; newest first.
        $end = strtoupper(substr(str_replace(['-', ' '], '', $search), -4));
        $cards = $this->cards;
        krsort($cards);
        $found = array_values(array_filter($cards, static fn(GiftCard $card): bool => $card->kind() === GiftCardKind::GiftCard
            && ($search === '' || MappedKeys::contains($card->recipientEmail(), $search) || MappedKeys::contains($card->recipientName(), $search) || $card->codeEnd() === $end)));

        return ['cards' => \array_slice($found, ($page - 1) * $perPage, $perPage), 'total' => \count($found)];
    }

    public function boughtWith(int $orderId): array
    {
        return array_values(array_filter($this->cards, static fn(GiftCard $card): bool => $card->orderId() === $orderId));
    }

    public function toRecipient(string $email): array
    {
        return array_values(array_filter($this->cards, static fn(GiftCard $card): bool => MappedKeys::same($card->recipientEmail(), mb_strtolower(trim($email)))));
    }

    public function save(GiftCard $card): void
    {
        $this->transactions?->written('A gift card');
        MappedKeys::refuseDuplicate($card, $this->cards);
        $id = new \ReflectionProperty(GiftCard::class, 'id');
        if ($id->getValue($card) === null && $card->kind() === GiftCardKind::StoreCredit) {
            $this->concurrently();
            if ($this->storeCreditOf((int) $card->customerId()) !== null) {
                // As the unique key on customer and kind refuses it.
                throw new \RuntimeException("Duplicate entry for the store credit of customer {$card->customerId()}.");
            }
        }
        if ($id->getValue($card) === null) {
            $id->setValue($card, $this->nextId++);
        }
        $this->cards[$card->id()] = $card;
    }

    public function add(GiftCardEntry $entry): void
    {
        $this->transactions?->written('A gift card\'s entry');
        if (!isset($this->cards[$entry->cardId()])) {
            // As the foreign key to its card refuses it.
            throw new \RuntimeException("Cannot add an entry: gift card {$entry->cardId()} is not there.");
        }
        new \ReflectionProperty(GiftCardEntry::class, 'id')->setValue($entry, $this->nextEntry++);
        $this->entries[] = $entry;
    }

    public function entries(int $cardId): array
    {
        return array_values(array_filter($this->entries, static fn(GiftCardEntry $entry): bool => $entry->cardId() === $cardId));
    }

    public function entriesOfOrder(int $orderId): array
    {
        return array_values(array_filter($this->entries, static fn(GiftCardEntry $entry): bool => $entry->orderId() === $orderId));
    }

    private function made(GiftCard $card): GiftCard
    {
        $this->save($card);

        return $card;
    }

    private function concurrently(): void
    {
        $before = $this->beforeStoreCredit;
        $this->beforeStoreCredit = null;
        if ($before !== null) {
            $before();
        }
    }

    private function locking(bool $lock): void
    {
        if ($lock) {
            $this->transactions?->requireOpen();
        }
    }
}
