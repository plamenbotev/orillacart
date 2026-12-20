<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Reviews;

use OrillaCart\Reviews\Domain\ReviewSettingsRepository;
use OrillaCart\Tests\Fixtures\Reviews\InMemoryReviewSettings;
use OrillaCart\Tests\Fixtures\Reviews\ReviewSettingsRepositoryContract;

/** The tests' review settings, to the same contract as the site's (OptionReviewSettingsRepositoryTest). */
final class InMemoryReviewSettingsTest extends ReviewSettingsRepositoryContract
{
    protected function settings(): ReviewSettingsRepository
    {
        return new InMemoryReviewSettings();
    }
}
