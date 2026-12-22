<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * What the shop asks its add-ons before it does it, with what the method is given (Asked). Erasing a person's data, what
 * became of a payment, a refund and removing test data are never asked about. Since version 42.
 */
enum Question: string
{
    /**
     * int $order: an order is being placed, by a customer or by staff. It is written, with its number, and saved only
     * when every add-on lets it. An add-on whose adjuster took something off for what the customer has with it (points,
     * a balance) takes that here: what it writes is saved with the order or not at all. Whoever places the order reads
     * why not. Since version 43
     */
    case PlaceOrder = 'place_order';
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
