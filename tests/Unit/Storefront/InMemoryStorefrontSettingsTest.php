<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Storefront;

use OrillaCart\Storefront\Domain\StorefrontSettingsRepository;
use OrillaCart\Tests\Fixtures\Storefront\InMemoryStorefrontSettings;
use OrillaCart\Tests\Fixtures\Storefront\StorefrontSettingsRepositoryContract;

/** The tests' storefront's settings, to the same contract as the site's (OptionStorefrontSettingsRepositoryTest). */
final class InMemoryStorefrontSettingsTest extends StorefrontSettingsRepositoryContract
{
    protected function storefront(): StorefrontSettingsRepository
    {
        return new InMemoryStorefrontSettings();
    }
}
