<?php

declare(strict_types=1);

namespace OrillaCart\Records\Infrastructure\Events;

use OrillaCart\Catalog\Domain\Event\CatalogItemsRemoved;
use OrillaCart\Ordering\Domain\Event\OrderDeleting;
use OrillaCart\Records\Application\ObjectStore;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * What add-ons keep about an order or a product goes with it, in its transaction. The database takes the records that
 * name it first; their indexed values, the add-ons' fields on it, and a record that names two, go here.
 */
#[AsEventListener(event: OrderDeleting::class, method: 'order')]
#[AsEventListener(event: CatalogItemsRemoved::class, method: 'products')]
final readonly class ForgetWithDeleted
{
    public function __construct(private ObjectStore $store) {}

    public function order(OrderDeleting $event): void
    {
        $this->store->forgetOrder($event->orderId);
    }

    public function products(CatalogItemsRemoved $event): void
    {
        foreach ($event->productIds as $productId) {
            $this->store->forgetProduct($productId);
        }
    }
}
