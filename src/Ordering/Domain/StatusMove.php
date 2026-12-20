<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

/**
 * What moving an order to a status does, as Order::moveTo() does it: whether the shop may, whether it records the
 * order paid, whether its items go back in stock. Read by whoever tells of the move before it is made (the
 * assistant's approval page), so what they say is what happens (PLAN 1134).
 */
final readonly class StatusMove
{
    public function __construct(
        public OrderStatus $to,
        /** The shop may make it: one of the order's next statuses (Order::nextStatuses()). */
        public bool $allowed,
        /** It records the order paid in full: an unpaid order completed, its money taken on delivery. */
        public bool $recordsPayment,
        /** The items the order holds go back in stock: it is cancelled. */
        public bool $givesBackStock,
        /** The order was paid before the move. */
        public bool $paid,
    ) {}
}
