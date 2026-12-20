<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Tests\Fixtures\Notifications\EmailSettingsRepositoryContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailSettingsRepository;

/** The tests' email settings, to the same contract as the site's (OptionEmailSettingsRepositoryTest). */
final class InMemoryEmailSettingsRepositoryTest extends EmailSettingsRepositoryContract
{
    protected function settings(): EmailSettingsRepository
    {
        return new InMemoryEmailSettingsRepository();
    }
}
