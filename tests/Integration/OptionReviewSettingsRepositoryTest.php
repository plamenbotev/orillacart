<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Reviews\Domain\ReviewSettingsRepository;
use OrillaCart\Reviews\Infrastructure\WordPress\OptionReviewSettingsRepository;
use OrillaCart\Tests\Fixtures\Reviews\ReviewSettingsRepositoryContract;

/** The review settings as the site keeps them, to the same contract as the tests' (InMemoryReviewSettingsTest). */
final class OptionReviewSettingsRepositoryTest extends ReviewSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionReviewSettingsRepository::OPTION, null);
        delete_option(OptionReviewSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionReviewSettingsRepository::OPTION) : update_option(OptionReviewSettingsRepository::OPTION, $this->before, true);
    }

    protected function settings(): ReviewSettingsRepository
    {
        return new OptionReviewSettingsRepository();
    }
}
