<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\PaymentUrls;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Payment\FakePaymentUrls;
use OrillaCart\Tests\Fixtures\Payment\PaymentUrlsContract;
use Psr\Clock\ClockInterface;

/** The tests' side, to the same contract as the site's (RestPaymentUrlsTest). */
final class FakePaymentUrlsTest extends PaymentUrlsContract
{
    protected function urls(Signatures $signatures, ClockInterface $clock): PaymentUrls
    {
        return new FakePaymentUrls($signatures, $clock);
    }
}
