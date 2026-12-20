<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Reviews;

use OrillaCart\Reviews\Domain\ReviewPolicy;
use OrillaCart\Reviews\Domain\ReviewSettings;
use OrillaCart\Reviews\Domain\ReviewSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the review settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then the choice as it was saved, each save replacing the one before.
 */
abstract class ReviewSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): ReviewSettingsRepository;

    public function testTheDefaultsUntilSavedThenTheChoiceAsSaved(): void
    {
        $settings = $this->settings();
        self::assertEquals(new ReviewSettings(), $settings->load());

        foreach (ReviewPolicy::cases() as $policy) {
            $settings->save(new ReviewSettings($policy));
            self::assertEquals(new ReviewSettings($policy), $settings->load());
        }
    }
}
