<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\GiftCards\Domain\GiftCardSettingsRepository;
use OrillaCart\GiftCards\Infrastructure\WordPress\OptionGiftCardSettingsRepository;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardSettingsRepositoryContract;

/** The gift card settings as the site keeps them, to the same contract as the tests' (MemoryGiftCardSettingsTest). */
final class OptionGiftCardSettingsRepositoryTest extends GiftCardSettingsRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionGiftCardSettingsRepository::OPTION, null);
        delete_option(OptionGiftCardSettingsRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionGiftCardSettingsRepository::OPTION) : update_option(OptionGiftCardSettingsRepository::OPTION, $this->before, true);
    }

    /** A new one each time, as each request reads the option again. */
    protected function settings(): GiftCardSettingsRepository
    {
        return new OptionGiftCardSettingsRepository();
    }
}
