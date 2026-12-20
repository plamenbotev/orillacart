<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Newsletter;

use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Tests\Fixtures\Newsletter\InMemoryNewsletterSettings;
use OrillaCart\Tests\Fixtures\Newsletter\NewsletterSettingsRepositoryContract;

/** The tests' newsletter settings, to the same contract as the site's (OptionNewsletterSettingsRepositoryTest). */
final class InMemoryNewsletterSettingsTest extends NewsletterSettingsRepositoryContract
{
    protected function settings(): NewsletterSettingsRepository
    {
        return new InMemoryNewsletterSettings();
    }
}
