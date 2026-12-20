<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\EmailTemplateRepositoryContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailTemplates;

/** The tests' edited email templates, to the same contract as MySQL's (DoctrineEmailTemplatesTest). */
final class InMemoryEmailTemplatesTest extends EmailTemplateRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryEmailTemplates $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryEmailTemplates();
        $this->store->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function templates(): EmailTemplateRepository
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
