<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Domain\LegalSettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\InMemoryLegalSettings;
use OrillaCart\Tests\Fixtures\Settings\LegalSettingsRepositoryContract;

/** The tests' legal pages, to the same contract as the site's (OptionLegalSettingsRepositoryTest). */
final class InMemoryLegalSettingsTest extends LegalSettingsRepositoryContract
{
    private InMemoryLegalSettings $legal;

    protected function setUp(): void
    {
        $this->legal = new InMemoryLegalSettings();
    }

    protected function legal(): LegalSettingsRepository
    {
        return $this->legal;
    }

    protected function givePassword(int $page): void
    {
        unset($this->legal->published[$page]);
    }
}
