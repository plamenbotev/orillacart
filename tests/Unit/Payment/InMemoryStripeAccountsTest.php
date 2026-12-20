<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\Stripe\StripeAccounts;
use OrillaCart\Tests\Fixtures\Payment\InMemoryStripeAccounts;
use OrillaCart\Tests\Fixtures\Payment\StripeAccountsContract;

/** The tests' Stripe accounts, to the same contract as the site's (WordPressStripeAccountsTest). */
final class InMemoryStripeAccountsTest extends StripeAccountsContract
{
    protected function accounts(): StripeAccounts
    {
        return new InMemoryStripeAccounts();
    }
}
