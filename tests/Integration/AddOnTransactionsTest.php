<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\AddOnTransactionsContract;

/** The transactions the shop's registry gives a plugin, on the site's database. */
final class AddOnTransactionsTest extends AddOnTransactionsContract
{
    protected function addOnTransactions(): Transactions
    {
        $registry = new \OrillaCart\Platform\Kernel(SiteContext::now())->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(Registry::class, $registry);

        return $registry->transactions();
    }
}
