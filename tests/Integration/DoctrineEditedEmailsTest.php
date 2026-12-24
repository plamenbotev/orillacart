<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineEditedEmails;
use OrillaCart\Tests\Fixtures\Notifications\EditedEmailsContract;

/** The emails the shop wrote, in MySQL, to the same contract as the tests' (InMemoryEditedEmailsTest). */
final class DoctrineEditedEmailsTest extends EditedEmailsContract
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

    protected function emails(): EditedEmails
    {
        return new DoctrineEditedEmails($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('edited_emails', 'name LIKE %s', self::PREFIX . '%');
    }
}
