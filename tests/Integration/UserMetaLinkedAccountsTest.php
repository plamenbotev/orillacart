<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Infrastructure\WordPress\UserMetaLinkedAccounts;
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
        $accounts = new UserMetaLinkedAccounts();
        $moment = new \DateTimeImmutable('2026-12-23 10:00:00 UTC');
        self::assertTrue($accounts->holds($this->user, $moment));

        $accounts->endAt($this->user, $moment);
        $accounts->endAt($this->user, $moment->modify('-1 hour'));

        self::assertSame([false, false, true], [$accounts->holds($this->user, $moment->modify('-1 second')), $accounts->holds($this->user, $moment), $accounts->holds($this->user, $moment->modify('+1 second'))], 'an earlier moment does not take the place of a later one');
    }

    public function testNothingHoldsForAnAccountThatIsGoneAndNothingIsKeptForIt(): void
    {
        $accounts = new UserMetaLinkedAccounts();
        $this->delete();

        $accounts->endAt($this->user, new \DateTimeImmutable('2026-12-23 10:00:00 UTC'));

        self::assertFalse($accounts->holds($this->user, new \DateTimeImmutable('2030-01-01 UTC')));
        self::assertSame('', get_user_meta($this->user, UserMetaLinkedAccounts::KEY, true));
    }

    private function delete(): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($this->user);
    }
}
