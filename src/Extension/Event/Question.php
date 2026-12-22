<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * What the shop asks its add-ons before it does it, with what the method is given (Asked). Erasing a person's data, what
 * became of a payment, a refund and removing test data are never asked about. Since version 42.
 */
enum Question: string
{
    /** int $order: someone deletes an order, cancelled or failed and never paid, for good */
    case DeleteOrder = 'delete_order';
    /**
     * int $order: someone cancels an unpaid order. Not asked when its payment failed, was given up or never came, nor
     * when its customer withdrew from the purchase
     */
    case CancelOrder = 'cancel_order';
    /** int $product: a product is deleted for good, by someone or by WordPress emptying its trash; not when it is put in the trash */
    case DeleteProduct = 'delete_product';
}
