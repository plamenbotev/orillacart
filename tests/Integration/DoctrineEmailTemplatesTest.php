<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineEmailTemplates;
use OrillaCart\Tests\Fixtures\Notifications\EmailTemplateRepositoryContract;

/** The edited email templates in MySQL, to the same contract as the tests' (InMemoryEmailTemplatesTest). */
final class DoctrineEmailTemplatesTest extends EmailTemplateRepositoryContract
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

    protected function templates(): EmailTemplateRepository
    {
        return new DoctrineEmailTemplates($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('email_templates', 'name LIKE %s', 'emails/contract-1160/%');
    }
}
