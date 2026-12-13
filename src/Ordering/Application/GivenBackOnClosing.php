<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

/**
 * What an order gave back when it closed unpaid, kept by a module above this one: what its gift cards and store
 * credit paid, the use of a once-only code. It may have been spent on another order since. Asked before a closed
 * order is opened again for money that came late (OrderPayments::paidAfterClosing).
 */
interface GivenBackOnClosing
{
    public const string TAG = 'orillacart.given_back_on_closing';

    /**
     * Why the order cannot take again what it gave back, in words for its history: one keeps it closed, and the
     * late money goes back; null when it can. Asked inside the transaction that opens the order, the order locked:
     * what is read is locked for it.
     */
    public function refusal(int $orderId): ?string;
}
