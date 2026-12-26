<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Shared\Persistence\Transactions;

/** An add-on that asks another server for what it takes off and what it charges: never while a transaction is open. */
final class AskedOutsideTransactions implements OrderAdjuster, OrderFee
{
    public int $asked = 0;

    public function __construct(private readonly Transactions $transactions) {}

    public function id(): string
    {
        return 'elsewhere';
    }

    public function adjust(AdjustmentQuery $query): array
    {
        $this->ask();

        return [new Adjustment('Loyalty', '-2')];
    }

    public function fee(FeeQuery $query): Fee
    {
        $this->ask();

        return new Fee('Packing', '3');
    }

    private function ask(): void
    {
        ++$this->asked;
        if ($this->transactions->isOpen()) {
            throw new \LogicException('Asked while the shop\'s rows are locked.');
        }
    }
}
