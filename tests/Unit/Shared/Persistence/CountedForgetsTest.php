<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Persistence;

use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Tests\Fixtures\CountedForgets;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shared\LoadedEntitiesContract;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryShippingClassRepository;

/**
 * The tests' loaded entities, to the same contract as Doctrine's (DoctrineLoadedEntitiesTest): in memory a store
 * keeps no copies apart from what it holds, so a statement past the entities is a change of what it holds.
 */
final class CountedForgetsTest extends LoadedEntitiesContract
{
    private ImmediateTransactions $transactions;
    private InMemoryShippingClassRepository $classes;

    protected function setUp(): void
    {
        $this->classes = new InMemoryShippingClassRepository();
        $this->classes->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function loadedEntities(): LoadedEntities
    {
        return new CountedForgets();
    }

    protected function classes(): ShippingClassRepository
    {
        return $this->classes;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function renamedPast(int $id, string $name): void
    {
        $this->transactions->run(fn() => $this->classes->find($id)?->rename($name));
    }

    protected function removedPast(int $id): void
    {
        $class = $this->classes->find($id);
        self::assertNotNull($class);
        $this->transactions->run(fn() => $this->classes->remove($class));
    }
}
