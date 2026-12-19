<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Stripe;

/**
 * Stripe answered a request with a 4xx that is about the request, not about Stripe being away: its message, its
 * error code, such as "charge_already_refunded" or "resource_missing", and the HTTP status. Whether that is a no,
 * or Stripe still working on the same request (409), is the gateway's to sort (ProviderAnswer).
 */
final class StripeRefused extends \RuntimeException
{
    public function __construct(string $message, public readonly string $stripeCode = '', public readonly int $status = 400)
    {
        parent::__construct($message);
    }
}
