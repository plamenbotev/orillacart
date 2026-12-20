<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Forms;

use OrillaCart\Forms\Domain\FormRepository;
use OrillaCart\Tests\Fixtures\Forms\FormRepositoryContract;
use OrillaCart\Tests\Fixtures\Forms\InMemoryFormRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' forms, to the same contract as MySQL's (DoctrineFormRepositoryTest). */
final class InMemoryFormRepositoryTest extends FormRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryFormRepository $forms;

    protected function setUp(): void
    {
        $this->forms = new InMemoryFormRepository();
        $this->forms->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function forms(): FormRepository
    {
        return $this->forms;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
