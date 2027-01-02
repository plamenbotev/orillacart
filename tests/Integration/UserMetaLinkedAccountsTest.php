<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Infrastructure\WordPress\UserMetaLinkedAccounts;
use OrillaCart\Platform\WordPress\NetworkShops;
use OrillaCart\Platform\WordPress\Upgrades\SiteUpgrades;
use OrillaCart\Shared\WordPress\OtherShops;
use PHPUnit\Framework\TestCase;

/** Runs inside wp-env. PLAN 1331: the moment an account's links ended is kept with the account, and goes with it. */
final class UserMetaLinkedAccountsTest extends TestCase
{
    private int $user = 0;

    protected function setUp(): void
    {
        $user = wp_insert_user(['user_login' => 'linked-' . uniqid(), 'user_email' => uniqid() . '@buyer.example', 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($user);
        $this->user = $user;
    }

    protected function tearDown(): void
    {
        $this->delete();
    }

    public function testWhatWasGivenUpToTheMomentTheLinksEndedHoldsNoMore(): void
    {
        $accounts = new UserMetaLinkedAccounts(self::others(false));
        $moment = new \DateTimeImmutable('2026-12-23 10:00:00 UTC');
        self::assertTrue($accounts->holds($this->user, $moment));

        $accounts->endAt($this->user, $moment);
        $accounts->endAt($this->user, $moment->modify('-1 hour'));

        self::assertSame([false, false, true], [$accounts->holds($this->user, $moment->modify('-1 second')), $accounts->holds($this->user, $moment), $accounts->holds($this->user, $moment->modify('+1 second'))], 'an earlier moment does not take the place of a later one');
    }

    public function testNothingHoldsForAnAccountThatIsGoneAndNothingIsKeptForIt(): void
    {
        $accounts = new UserMetaLinkedAccounts(self::others(false));
        $this->delete();

        $accounts->endAt($this->user, new \DateTimeImmutable('2026-12-23 10:00:00 UTC'));

        self::assertFalse($accounts->holds($this->user, new \DateTimeImmutable('2030-01-01 UTC')));
        self::assertSame('', get_user_meta($this->user, UserMetaLinkedAccounts::KEY, true));
    }

    public function testTheMomentsStayWhileAnotherSiteOfTheNetworkKeepsItsShopsData(): void
    {
        $moment = new \DateTimeImmutable('2026-12-23 10:00:00 UTC');
        new UserMetaLinkedAccounts(self::others(false))->endAt($this->user, $moment);

        // Another site kept its shop's tables, and in them the links this account ended.
        $kept = new UserMetaLinkedAccounts(self::others(true));
        $kept->uninstall();

        self::assertFalse($kept->holds($this->user, $moment), 'what ended stays ended, on every site');
        self::assertSame((string) $moment->getTimestamp(), get_user_meta($this->user, UserMetaLinkedAccounts::KEY, true));
    }

    public function testTheMomentsGoWithTheLastShopThatKeptItsData(): void
    {
        $moment = new \DateTimeImmutable('2026-12-23 10:00:00 UTC');
        $last = new UserMetaLinkedAccounts(self::others(false));
        $last->endAt($this->user, $moment);

        $last->uninstall();

        self::assertSame('', get_user_meta($this->user, UserMetaLinkedAccounts::KEY, true));
    }

    public function testASingleSiteHasNoOtherShopToKeepThemFor(): void
    {
        $context = SiteContext::now();
        $shops = new NetworkShops(new SiteUpgrades($context), $context);

        // The test site is one site; on a network the answer is the other sites'.
        self::assertFalse(!is_multisite() && $shops->keepData());
    }

    private static function others(bool $keepData): OtherShops
    {
        return new readonly class ($keepData) implements OtherShops {
            public function __construct(private bool $keepData) {}

            public function each(\Closure $step): void {}

            public function keepData(): bool
            {
                return $this->keepData;
            }
        };
    }

    private function delete(): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($this->user);
    }
}
