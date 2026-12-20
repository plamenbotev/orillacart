<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Forms;

use OrillaCart\Forms\Domain\FormUploadRepository;
use OrillaCart\Tests\Fixtures\Forms\FormUploadRepositoryContract;
use OrillaCart\Tests\Fixtures\Forms\InMemoryFormUploadRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' uploads, to the same contract as MySQL's (DoctrineFormUploadRepositoryTest). */
final class InMemoryFormUploadRepositoryTest extends FormUploadRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryFormUploadRepository $uploads;

    protected function setUp(): void
    {
        $this->uploads = new InMemoryFormUploadRepository();
        $this->uploads->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function uploads(): FormUploadRepository
    {
        return $this->uploads;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}

    protected function order(int $which = 0): int
    {
        return 990_116_101 + $which;
    }
}
