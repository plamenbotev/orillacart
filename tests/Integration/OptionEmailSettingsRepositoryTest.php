<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailSettingsRepository;
use OrillaCart\Tests\Fixtures\Notifications\EmailSettingsRepositoryContract;
use Psr\Log\NullLogger;

/** The email settings as the site keeps them, to the same contract as the tests' (InMemoryEmailSettingsRepositoryTest). */
final class OptionEmailSettingsRepositoryTest extends EmailSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionEmailSettingsRepository::OPTION, null);
        delete_option(OptionEmailSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionEmailSettingsRepository::OPTION) : update_option(OptionEmailSettingsRepository::OPTION, $this->before, true);
    }

    protected function settings(): EmailSettingsRepository
    {
        return new OptionEmailSettingsRepository(new NullLogger());
    }
}
