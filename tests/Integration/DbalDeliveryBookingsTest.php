<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shipping\Application\DeliveryBookings;
use OrillaCart\Shipping\Infrastructure\Doctrine\DbalDeliveryBookings;
use OrillaCart\Tests\Fixtures\Shipping\DeliveryBookingsContract;

/** The delivery places in MySQL, to the same contract as the tests' (InMemoryDeliveryBookingsTest). */
final class DbalDeliveryBookingsTest extends DeliveryBookingsContract
{
    private EntityManagerInterface $entities;

    protected function setUp(): void
    {
        $this->entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function bookings(): DeliveryBookings
    {
        return new DbalDeliveryBookings($this->entities);
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->entities->getConnection()->transactional(static fn(): mixed => $work());
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE delivery_key LIKE %s', $wpdb->prefix . 'orillacart_delivery_bookings', '9001%'));
    }
}
