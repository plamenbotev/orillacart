<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Tests\Fixtures\Settings\SettingsRepositoryContract;
use Psr\Log\NullLogger;

/** The shop's settings as the site keeps them, to the same contract as the tests' (InMemorySettingsRepositoryTest). */
final class OptionSettingsRepositoryTest extends SettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionSettingsRepository::OPTION, null);
        delete_option(OptionSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionSettingsRepository::OPTION) : update_option(OptionSettingsRepository::OPTION, $this->before, true);
    }

    protected function settings(): SettingsRepository
    {
        return new OptionSettingsRepository(new NullLogger());
    }
}
