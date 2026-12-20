<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\InMemorySettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\SettingsRepositoryContract;

/** The tests' shop's settings, to the same contract as the site's (OptionSettingsRepositoryTest). */
final class InMemorySettingsRepositoryTest extends SettingsRepositoryContract
{
    protected function settings(): SettingsRepository
    {
        return new InMemorySettingsRepository();
    }
}
