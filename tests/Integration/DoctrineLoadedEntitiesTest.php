<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Infrastructure\Doctrine\DoctrineShippingClassRepository;
use OrillaCart\Tests\Fixtures\Shared\LoadedEntitiesContract;

/** Doctrine's loaded entities, to the same contract as the tests' (CountedForgetsTest). */
final class DoctrineLoadedEntitiesTest extends LoadedEntitiesContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function loadedEntities(): LoadedEntities
    {
        return $this->loaded();
    }

    protected function classes(): ShippingClassRepository
    {
        return new DoctrineShippingClassRepository($this->entities());
    }

    protected function renamedPast(int $id, string $name): void
    {
        $connection = $this->entities()->getConnection();
        $this->inTransaction(static fn() => $connection->executeStatement('UPDATE ' . self::table() . ' SET name = ? WHERE id = ?', [$name, $id]));
    }

    protected function removedPast(int $id): void
    {
        $connection = $this->entities()->getConnection();
        $this->inTransaction(static fn() => $connection->executeStatement('DELETE FROM ' . self::table() . ' WHERE id = ?', [$id]));
    }

    private static function table(): string
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb->prefix . 'orillacart_shipping_classes';
    }

    private function clean(): void
    {
        $this->deleteOwn('shipping_classes', 'name LIKE %s', self::PREFIX . '%');
    }
}
