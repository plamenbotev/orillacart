<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\PaymentForms;
use OrillaCart\Tests\Fixtures\Payment\InMemoryPaymentForms;
use OrillaCart\Tests\Fixtures\Payment\PaymentFormsContract;

/** The tests' side, to the same contract as the site's (TransientPaymentFormsTest). */
final class InMemoryPaymentFormsTest extends PaymentFormsContract
{
    protected function forms(): PaymentForms
    {
        return new InMemoryPaymentForms();
    }
}
