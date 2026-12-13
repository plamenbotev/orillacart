<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

/**
 * Where customers see an order.
 */
interface OrderLinks
{
    /** The page showing the order with this key: where checkout and payment providers send the customer. */
    public function receiptUrl(int $orderNumber): string;

    /** The link that downloads a bought file. */
    public function downloadUrl(#[\SensitiveParameter] string $token): string;

    /**
     * Where a customer whose way back to the order expired finds it by its number and email, and is told so: a
     * payment provider's return long after the payment started.
     */
    public function lookupUrl(): string;

    /** Where a customer sees their orders, or finds one by its number and email: the account page, with no key in the link. */
    public function ordersUrl(): string;
}
