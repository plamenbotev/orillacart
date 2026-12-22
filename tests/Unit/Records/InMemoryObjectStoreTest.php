<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Records\InMemoryObjectStore;
use OrillaCart\Tests\Fixtures\Records\ObjectStoreContract;

/** The tests' store of the add-ons' records, to the same contract as the database's (DoctrineObjectStoreTest). */
final class InMemoryObjectStoreTest extends ObjectStoreContract
{
    private ?InMemoryObjectStore $store = null;
    private ?ImmediateTransactions $transactions = null;

    protected function store(): ObjectStore
    {
        if ($this->store === null) {
            $this->store = new InMemoryObjectStore($this->clock);
            $this->store->transactions = $this->transactions ??= new ImmediateTransactions();
            $this->store->shop['order'] = [71, 72];
        }

        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        $this->store();

        return ($this->transactions ??= new ImmediateTransactions())->run($work);
    }

    protected function forget(): void {}

    protected function order(int $which = 0): int
    {
        return 71 + $which;
    }
}
