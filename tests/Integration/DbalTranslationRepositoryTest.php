<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tests\Fixtures\Translations\TranslationRepositoryContract;
use OrillaCart\Translations\Domain\TranslationRepository;
use OrillaCart\Translations\Infrastructure\Doctrine\DbalTranslationRepository;

/** The translations in MySQL, to the same contract as the tests' (InMemoryTranslationsTest). */
final class DbalTranslationRepositoryTest extends TranslationRepositoryContract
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

    protected function translations(): TranslationRepository
    {
        return new DbalTranslationRepository($this->entities(), $this->transactions());
    }

    private function clean(): void
    {
        foreach (['translations', 'translation_service_copies'] as $table) {
            $this->deleteOwn($table, 'object_type IN (%s, %s)', self::TYPE, self::OTHER);
        }
    }
}
