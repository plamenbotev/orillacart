<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineQueuedMails;
use OrillaCart\Tests\Fixtures\Notifications\QueuedMailsContract;

/** The emails waiting to be sent in MySQL, to the same contract as the tests' (InMemoryQueuedMailsTest). */
final class DoctrineQueuedMailsTest extends QueuedMailsContract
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

    protected function queuedMails(): QueuedMails
    {
        return new DoctrineQueuedMails($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('queued_mail', 'queued_at < %s OR queued_at BETWEEN %s AND %s', '1991-01-01', '2030-01-01', '2030-01-02');
    }
}
