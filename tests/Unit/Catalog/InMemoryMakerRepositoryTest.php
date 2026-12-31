<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryMakerRepository;
use OrillaCart\Tests\Fixtures\Catalog\MakerRepositoryContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' makers, to the same contract as MySQL's (DoctrineMakerRepositoryTest). */
final class InMemoryMakerRepositoryTest extends MakerRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryMakerRepository $makers;

    protected function setUp(): void
    {
        $this->makers = new InMemoryMakerRepository($this->transactions = new ImmediateTransactions());
    }

    protected function makers(): MakerRepository
    {
        return $this->makers;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
