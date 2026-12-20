<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Newsletter\Infrastructure\WordPress\OptionNewsletterSettingsRepository;
use OrillaCart\Tests\Fixtures\Newsletter\NewsletterSettingsRepositoryContract;

/** The newsletter settings as the site keeps them, to the same contract as the tests' (InMemoryNewsletterSettingsTest). */
final class OptionNewsletterSettingsRepositoryTest extends NewsletterSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionNewsletterSettingsRepository::OPTION, null);
        delete_option(OptionNewsletterSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionNewsletterSettingsRepository::OPTION) : update_option(OptionNewsletterSettingsRepository::OPTION, $this->before, true);
    }

    protected function settings(): NewsletterSettingsRepository
    {
        return new OptionNewsletterSettingsRepository();
    }
}
