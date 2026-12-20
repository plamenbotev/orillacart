<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Shared\View\EditedTemplates;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\EditedTemplatesContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailTemplates;

/** The tests' edited templates as the loader reads them, to the same contract as MySQL's (DoctrineEditedTemplatesTest). */
final class InMemoryEditedTemplatesTest extends EditedTemplatesContract
{
    private ImmediateTransactions $transactions;
    private InMemoryEmailTemplates $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryEmailTemplates();
        $this->store->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function editedTemplates(): EditedTemplates
    {
        return $this->store;
    }

    protected function templates(): EmailTemplateRepository
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
