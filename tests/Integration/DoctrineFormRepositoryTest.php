<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Forms\Domain\FormRepository;
use OrillaCart\Forms\Infrastructure\Doctrine\DoctrineFormRepository;
use OrillaCart\Tests\Fixtures\Forms\FormRepositoryContract;

/** The forms in MySQL, to the same contract as the tests' (InMemoryFormRepositoryTest). */
final class DoctrineFormRepositoryTest extends FormRepositoryContract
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

    protected function forms(): FormRepository
    {
        return new DoctrineFormRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('forms', 'name LIKE %s', 'Contract form %');
    }
}
