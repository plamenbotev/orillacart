<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Tests\Fixtures\Extension\AddOnTransactionsContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

final class ImmediateAddOnTransactionsTest extends AddOnTransactionsContract
{
    protected function addOnTransactions(): Transactions
    {
        return new ImmediateTransactions();
    }
}
