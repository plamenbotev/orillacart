<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions as ShopTransactions;

/** The shop's transactions, as add-ons use them. */
final readonly class AddOnTransactions implements Transactions
{
    public function __construct(
        private ShopTransactions $transactions,
        private OnceKept $onceKept,
    ) {}

    public function run(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    public function onceSaved(\Closure $work): void
    {
        $this->onceKept->defer($work);
    }

    public function afterwards(\Closure $work): void
    {
        $this->transactions->afterwards($work);
    }
}
