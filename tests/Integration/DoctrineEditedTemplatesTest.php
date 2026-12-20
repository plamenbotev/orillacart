<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\EmailTemplateRepository;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineEmailTemplates;
use OrillaCart\Shared\View\EditedTemplates;
use OrillaCart\Tests\Fixtures\Notifications\EditedTemplatesContract;

/** The edited templates in MySQL as the loader reads them, to the same contract as the tests' (InMemoryEditedTemplatesTest). */
final class DoctrineEditedTemplatesTest extends EditedTemplatesContract
{
    use ContractInMySql;

    private ?DoctrineEmailTemplates $store = null;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function editedTemplates(): EditedTemplates
    {
        return $this->store();
    }

    protected function templates(): EmailTemplateRepository
    {
        return $this->store();
    }

    private function store(): DoctrineEmailTemplates
    {
        return $this->store ??= new DoctrineEmailTemplates($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('email_templates', 'name LIKE %s OR name = %s', self::PREFIX . '%', self::NOT_AN_EMAIL);
    }
}
