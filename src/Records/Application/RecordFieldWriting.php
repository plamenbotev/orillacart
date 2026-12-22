<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Search\Application\SearchIndexing;
use OrillaCart\Shared\Persistence\Transactions;

/** Writes checked values of an add-on's fields on one of the shop's records: all of them or none. */
final readonly class RecordFieldWriting
{
    /** @param \Closure(): SearchIndexing $indexing a closure: the index is built from these fields too */
    public function __construct(private ObjectStore $store, private Accounts $accounts, private Transactions $transactions, private \Closure $indexing) {}

    /**
     * A customer's fields are written on the shop's own customers only: not on its staff, and on a network not on
     * another site's users.
     *
     * @param string               $kind    product, order or customer
     * @param array<string, mixed> $values  by field, as the store keeps them; null clears one
     * @param bool                 $filters whether shoppers filter the catalogue by one of them
     *
     * @throws CustomerNotFound
     * @throws RecordRefused for a product or an order that is not there
     */
    public function write(RecordOwner $owner, string $kind, int $id, array $values, bool $filters): void
    {
        if ($kind === 'customer' ? !$this->accounts->isShopCustomer($id) : !$this->store->exists($kind, $id)) {
            throw $kind === 'customer' ? new CustomerNotFound($id) : new RecordRefused('There is no %s %d in this shop.', values: [$kind, $id]);
        }
        $this->transactions->run(function () use ($owner, $kind, $id, $values, $filters): void {
            foreach ($values as $field => $value) {
                $this->store->setField($owner, $kind, $id, $field, $value);
            }
            if ($filters) {
                ($this->indexing)()->queue([$id]);
            }
        });
    }
}
