<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\PayPal;

/**
 * PayPal answered a request with a 4xx that is about the request, not about PayPal being away: the HTTP status,
 * PayPal's issue, such as "REFUND_AMOUNT_EXCEEDED", and its message. Whether that is a no, or PayPal still working
 * on the same request id (409), is the gateway's to sort (ProviderAnswer).
 */
final class PayPalRefused extends \RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $issue, string $message)
    {
        parent::__construct($message);
    }
}
