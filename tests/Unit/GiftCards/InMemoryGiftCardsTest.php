<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\GiftCards;

use OrillaCart\GiftCards\Domain\GiftCardRepository;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardRepositoryContract;
use OrillaCart\Tests\Fixtures\GiftCards\InMemoryGiftCards;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' gift cards, to the same contract as MySQL's (DoctrineGiftCardRepositoryTest). */
final class InMemoryGiftCardsTest extends GiftCardRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryGiftCards $cards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cards = new InMemoryGiftCards($this->transactions = new ImmediateTransactions());
    }

    protected function cards(): GiftCardRepository
    {
        return $this->cards;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
