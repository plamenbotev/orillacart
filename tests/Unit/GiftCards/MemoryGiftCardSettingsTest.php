<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\GiftCards;

use OrillaCart\GiftCards\Domain\GiftCardSettingsRepository;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardSettingsRepositoryContract;
use OrillaCart\Tests\Fixtures\GiftCards\MemoryGiftCardSettings;

/** The tests' gift card settings, to the same contract as the site's (OptionGiftCardSettingsRepositoryTest). */
final class MemoryGiftCardSettingsTest extends GiftCardSettingsRepositoryContract
{
    private MemoryGiftCardSettings $settings;

    protected function setUp(): void
    {
        $this->settings = new MemoryGiftCardSettings();
    }

    protected function settings(): GiftCardSettingsRepository
    {
        return $this->settings;
    }
}
