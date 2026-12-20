<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Application\AccountLinks;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the links signing up sends people to does, the site's and the tests' alike (PLAN 1160): the
 * account page's address; a new account's link is that page with its token, read back whole; and logging in and
 * a lost password come back to the account page.
 */
abstract class AccountLinksContract extends TestCase
{
    /** The query a new account's link carries its token in. */
    protected const string CONFIRM = 'orillacart_account';

    abstract protected function links(): AccountLinks;

    public function testANewAccountsLinkIsTheAccountPageWithItsTokenReadBackWhole(): void
    {
        $links = $this->links();
        $account = $links->accountUrl();
        self::assertMatchesRegularExpression('#^https?://[^/?]+#', $account, 'whole, with its host');

        $token = 'a1b2+c3/d4=e5&f6';
        $confirm = $links->confirmUrl($token);
        $query = self::query($confirm);
        self::assertSame($token, $query[self::CONFIRM] ?? null, 'the token, read back whole');
        unset($query[self::CONFIRM]);
        self::assertSame([self::page($account), self::query($account)], [self::page($confirm), $query], 'on the account page');
    }

    public function testLoggingInAndALostPasswordComeBackToTheAccountPage(): void
    {
        $links = $this->links();
        $account = $links->accountUrl();

        self::assertSame($account, self::query($links->loginUrl())['redirect_to'] ?? null);
        $lost = self::query($links->lostPasswordUrl());
        self::assertSame(['lostpassword', $account], [$lost['action'] ?? null, $lost['redirect_to'] ?? null]);
        self::assertSame(self::page($links->loginUrl()), self::page($links->lostPasswordUrl()), 'both on the log-in page');
    }

    /** @return array<int|string, mixed> the link's query, read as PHP reads a request's */
    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return $query;
    }

    /** The link without its query. */
    private static function page(string $url): string
    {
        return explode('?', $url, 2)[0];
    }
}
