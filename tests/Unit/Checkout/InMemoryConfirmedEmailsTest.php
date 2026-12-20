<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Checkout\Application\ConfirmedEmails;
use OrillaCart\Tests\Fixtures\Checkout\ConfirmedEmailsContract;
use OrillaCart\Tests\Fixtures\Checkout\InMemoryConfirmedEmails;

/** The tests' confirmed emails, to the same contract as the site's (TransientConfirmedEmailsTest). */
final class InMemoryConfirmedEmailsTest extends ConfirmedEmailsContract
{
    protected function emails(): ConfirmedEmails
    {
        return new InMemoryConfirmedEmails($this->clock);
    }
}
