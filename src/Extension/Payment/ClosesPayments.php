<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Payment;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;

/**
 * A gateway that can close a payment the customer has not finished, so that it can no longer take money. An order
 * has one payment the customer may still finish: before it starts another (the customer pays again from their
 * receipt, another way or the same), the shop closes the earlier ones, and starts none while one may have taken the
 * money. A gateway whose provider takes the money without the shop (a checkout page that charges) closes it there;
 * one where the shop takes it (a capture after the customer approves) need only say nothing was taken, since the
 * shop never takes money for a payment it closed. Without this, a customer who left a payment open and pays again
 * may pay twice, and the shop is told to give one back. Since version 34.
 */
interface ClosesPayments extends PaymentGateway
{
    /**
     * True when the payment can take no money now: closed, run out, or never paid. False when it was paid, or its
     * money may be on its way: the shop then starts no other.
     *
     * @param string $reference the payment's reference, as PaymentStart gave it
     *
     * @throws ProviderUnavailable when the provider cannot be asked: the shop starts no other for now
     */
    public function close(string $reference, Settings $settings): bool;
}
