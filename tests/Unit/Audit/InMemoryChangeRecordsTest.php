<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Audit;

use OrillaCart\Audit\Domain\ChangeRecordRepository;
use OrillaCart\Tests\Fixtures\Audit\ChangeRecordRepositoryContract;
use OrillaCart\Tests\Fixtures\Audit\InMemoryChangeRecords;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' change log, to the same contract as MySQL's (DoctrineChangeRecordRepositoryTest). */
final class InMemoryChangeRecordsTest extends ChangeRecordRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryChangeRecords $records;

    protected function setUp(): void
    {
        $this->records = new InMemoryChangeRecords();
        $this->records->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function changeRecords(): ChangeRecordRepository
    {
        return $this->records;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
