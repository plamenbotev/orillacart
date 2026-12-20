<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\GiftCards;

use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\GiftCards\Domain\GiftCardSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the gift card settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then the choice as it was saved, each save replacing the one before.
 */
abstract class GiftCardSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): GiftCardSettingsRepository;

    public function testTheDefaultsUntilSavedThenTheChoiceAsSaved(): void
    {
        $settings = $this->settings();
        self::assertEquals(new GiftCardSettings(), $settings->load(), 'sold as no product, for ever, paid with money only');

        $settings->save(new GiftCardSettings([12, 7], 24, false));
        self::assertEquals(new GiftCardSettings([12, 7], 24, false), $settings->load(), 'the products in the order given');

        $settings->save(new GiftCardSettings([], null, true));
        self::assertEquals(new GiftCardSettings(), $settings->load(), 'a save replaces the one before');
    }
}
