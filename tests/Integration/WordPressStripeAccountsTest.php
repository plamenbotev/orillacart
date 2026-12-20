<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Application\Stripe\StripeAccounts;
use OrillaCart\Payment\Infrastructure\Stripe\WordPressStripeAccounts;
use OrillaCart\Tests\Fixtures\Payment\StripeAccountsContract;

/** The Stripe accounts as the site keeps them, to the same contract as the tests' (InMemoryStripeAccountsTest). */
final class WordPressStripeAccountsTest extends StripeAccountsContract
{
    private const string OPTION = 'orillacart_stripe_accounts';

    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(self::OPTION, null);
        delete_option(self::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(self::OPTION) : update_option(self::OPTION, $this->before, false);
    }

    protected function accounts(): StripeAccounts
    {
        return new WordPressStripeAccounts();
    }
}
