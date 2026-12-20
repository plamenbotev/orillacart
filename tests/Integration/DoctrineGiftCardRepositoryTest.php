<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\GiftCards\Infrastructure\Doctrine\DoctrineGiftCardRepository;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardRepositoryContract;

/** The gift cards in MySQL, to the same contract as the tests' (InMemoryGiftCardsTest). */
final class DoctrineGiftCardRepositoryTest extends GiftCardRepositoryContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        // The run's entries by their notes, its cards by their recipients and its customer, then its orders.
        $this->deleteOwn('gift_card_entries', 'note LIKE %s', '%' . $this->tag());
        $this->deleteOwn('gift_cards', 'recipient_email LIKE %s OR customer_id = %d', '%' . $this->tag() . '%', $this->customer());
        $this->deleteOrders();
    }

    protected function cards(): GiftCardRepository
    {
        return new DoctrineGiftCardRepository($this->entities());
    }
}
