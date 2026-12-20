<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Forms\Domain\FormUploadRepository;
use OrillaCart\Forms\Infrastructure\Doctrine\DoctrineFormUploadRepository;
use OrillaCart\Tests\Fixtures\Forms\FormUploadRepositoryContract;

/** The uploads in MySQL, to the same contract as the tests' (InMemoryFormUploadRepositoryTest). */
final class DoctrineFormUploadRepositoryTest extends FormUploadRepositoryContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        $this->deleteOrders();
    }

    protected function uploads(): FormUploadRepository
    {
        return new DoctrineFormUploadRepository($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('form_uploads', 'sender LIKE %s', 'contract-1160-%');
    }
}
