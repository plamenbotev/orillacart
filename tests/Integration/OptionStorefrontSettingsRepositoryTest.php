<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Storefront\Domain\StorefrontSettingsRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionStorefrontSettingsRepository;
use OrillaCart\Tests\Fixtures\Storefront\StorefrontSettingsRepositoryContract;

/** The storefront's settings as the site keeps them, to the same contract as the tests' (InMemoryStorefrontSettingsTest). */
final class OptionStorefrontSettingsRepositoryTest extends StorefrontSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionStorefrontSettingsRepository::OPTION, null);
        delete_option(OptionStorefrontSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionStorefrontSettingsRepository::OPTION) : update_option(OptionStorefrontSettingsRepository::OPTION, $this->before, true);
    }

    protected function storefront(): StorefrontSettingsRepository
    {
        return new OptionStorefrontSettingsRepository();
    }
}
