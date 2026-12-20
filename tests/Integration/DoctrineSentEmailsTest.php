<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineSentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentEmailsContract;

/** The emails sent in MySQL, to the same contract as the tests' (InMemorySentEmailsTest). */
final class DoctrineSentEmailsTest extends SentEmailsContract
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

    protected function sentEmails(): SentEmails
    {
        return new DoctrineSentEmails($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('sent_emails', 'job LIKE %s', 'contract-1160:%');
    }
}
