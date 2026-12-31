<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Payment\Application\Dto\PaymentForm;

/**
 * The forms that take customers to providers which want one posted (PaymentStart::post()). Each is kept for a short
 * while under a random token, at an address of the shop's own whose page posts it: whatever sends the customer on
 * (the checkout, Pay now, an agent) has a plain address to send them to, as for any other provider.
 */
interface PaymentForms
{
    /** The parameter of the address that carries the token. */
    public const string TOKEN = 'orillacart_payment_form';
    /** How long the address works: a form holds what the customer typed, and a provider takes no old one. */
    public const int SECONDS = 3600;

    /** The address whose page posts the form, or null when the shop could not keep it. */
    public function keep(PaymentForm $form): ?string;

    /** The form kept under the token; null when there is none, or its time is over. */
    public function find(#[\SensitiveParameter] string $token): ?PaymentForm;
}
