<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Application\PaymentUrls;
use OrillaCart\Payment\Infrastructure\WordPress\RestPaymentUrls;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Payment\PaymentUrlsContract;
use Psr\Clock\ClockInterface;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakePaymentUrlsTest). */
final class RestPaymentUrlsTest extends PaymentUrlsContract
{
    protected function urls(Signatures $signatures, ClockInterface $clock): PaymentUrls
    {
        return new RestPaymentUrls($signatures, $clock);
    }
}
