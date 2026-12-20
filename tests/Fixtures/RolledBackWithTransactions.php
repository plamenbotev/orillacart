<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

/**
 * An in-memory store of what the site keeps in WordPress's options (the settings, the stock alerted of, the import
 * registrations), as strict as those are (PLAN 1194): WordPress writes them on the shop's database connection, so a
 * transaction of the shop's that fails takes them back, and the store holds again what it held when it began. A
 * write outside one is not refused: the shop's write check sees only its own statements, not WordPress's.
 */
trait RolledBackWithTransactions
{
    public ?ImmediateTransactions $transactions = null {
        set(?ImmediateTransactions $value) {
            $this->transactions = $value;
            $value?->keeps($this);
        }
    }
}
