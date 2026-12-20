<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Translations\InMemoryTranslations;
use OrillaCart\Tests\Fixtures\Translations\TranslationRepositoryContract;
use OrillaCart\Translations\Domain\TranslationRepository;

/** The tests' translations, to the same contract as MySQL's (DbalTranslationRepositoryTest). */
final class InMemoryTranslationsTest extends TranslationRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryTranslations $translations;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->translations = new InMemoryTranslations();
        $this->translations->transactions = $this->transactions;
    }

    protected function translations(): TranslationRepository
    {
        return $this->translations;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
