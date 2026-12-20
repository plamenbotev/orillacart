<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Audit\Domain\ChangeRecordRepository;
use OrillaCart\Audit\Infrastructure\Doctrine\DoctrineChangeRecordRepository;
use OrillaCart\Tests\Fixtures\Audit\ChangeRecordRepositoryContract;

/** The change log in MySQL, to the same contract as the tests' (InMemoryChangeRecordsTest). */
final class DoctrineChangeRecordRepositoryTest extends ChangeRecordRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function changeRecords(): ChangeRecordRepository
    {
        return new DoctrineChangeRecordRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('change_log', 'area LIKE %s', 'contract-1160 %');
    }
}
