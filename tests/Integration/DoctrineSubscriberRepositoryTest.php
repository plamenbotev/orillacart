<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Newsletter\Infrastructure\Doctrine\DoctrineSubscriberRepository;
use OrillaCart\Tests\Fixtures\Newsletter\SubscriberRepositoryContract;

/** The newsletter's sign-ups in MySQL, to the same contract as the tests' (InMemorySubscribersTest). */
final class DoctrineSubscriberRepositoryTest extends SubscriberRepositoryContract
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

    protected function subscribers(): SubscriberRepository
    {
        return new DoctrineSubscriberRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('newsletter_subscribers', 'email LIKE %s', 'contract-1160-%');
    }
}
