<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Storefront;

use OrillaCart\Storefront\Domain\SharingTags;
use OrillaCart\Storefront\Domain\StorefrontSettings;
use OrillaCart\Storefront\Domain\StorefrontSettingsRepository;
use OrillaCart\Storefront\Domain\StoreNotice;
use OrillaCart\Storefront\Domain\WishlistPolicy;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the storefront's settings does, the site's and the tests' alike (PLAN 1160): the defaults
 * until saved, then every choice and the store notice as saved, each save replacing the one before.
 */
abstract class StorefrontSettingsRepositoryContract extends TestCase
{
    abstract protected function storefront(): StorefrontSettingsRepository;

    public function testTheDefaultsUntilSaved(): void
    {
        self::assertEquals(new StorefrontSettings(), $this->storefront()->load());
    }

    public function testEveryChoiceAndTheNoticeAreKeptAsSaved(): void
    {
        $storefront = $this->storefront();
        $chosen = new StorefrontSettings(false, SharingTags::Never, WishlistPolicy::Accounts, false, true, false, false, new StoreNotice(true, 'Free delivery this week', '/sale', 'See the sale', false));
        $storefront->save($chosen);

        self::assertEquals($chosen, $storefront->load(), 'every choice, none at its default');

        $storefront->save(new StorefrontSettings(wishlist: WishlistPolicy::Off));
        self::assertEquals(new StorefrontSettings(wishlist: WishlistPolicy::Off), $storefront->load(), 'the later save replaces the earlier');
    }
}
