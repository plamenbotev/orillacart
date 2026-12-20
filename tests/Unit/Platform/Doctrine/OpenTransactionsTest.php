<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use OrillaCart\Platform\Doctrine\OpenTransactions;
use PHPUnit\Framework\TestCase;

/** The one count of the shop's open transactions, per connection or handle (PLAN 1213). */
final class OpenTransactionsTest extends TestCase
{
    public function testANestedTransactionIsOpenUntilTheOutermostEnds(): void
    {
        $count = new OpenTransactions();
        [$one, $other] = [new \stdClass(), new \stdClass()];
        self::assertFalse($count->open($one));
        $count->begun($one);
        $count->begun($one);
        $count->ended($one);
        self::assertTrue($count->open($one), 'the outer one is still open');
        self::assertFalse($count->open($other), 'each connection counts its own');
        $count->ended($one);
        self::assertFalse($count->open($one));
        $count->ended($one);
        self::assertFalse($count->open($one), 'an end too many leaves it closed, not below');
        $count->begun($one);
        self::assertTrue($count->open($one));
    }
}
