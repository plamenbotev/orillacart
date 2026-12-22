<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Infrastructure\Doctrine\DoctrineObjectStore;
use OrillaCart\Tests\Fixtures\Records\ObjectStoreContract;

/** The add-ons' records in MySQL, to the same contract as the tests' (InMemoryObjectStoreTest). */
final class DoctrineObjectStoreTest extends ObjectStoreContract
{
    use ContractInMySql;

    protected function tearDown(): void
    {
        $this->deleteOwn('addon_records', 'owner IN (%s, %s)', 'plugin:' . self::NAME, 'script:' . self::NAME);
        $this->deleteOwn('addon_fields', 'owner IN (%s, %s)', 'plugin:' . self::NAME, 'script:' . self::NAME);
        $this->deleteOrders();
    }

    protected function store(): ObjectStore
    {
        return new DoctrineObjectStore($this->entities(), $this->clock, $this->transactions(), $this->loaded());
    }
}
