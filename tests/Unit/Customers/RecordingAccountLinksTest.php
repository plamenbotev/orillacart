<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Application\AccountLinks;
use OrillaCart\Tests\Fixtures\Customers\AccountLinksContract;
use OrillaCart\Tests\Fixtures\Customers\RecordingAccountMail;

/** The tests' links of signing up, to the same contract as the site's (StorefrontAccountLinksTest). */
final class RecordingAccountLinksTest extends AccountLinksContract
{
    protected function links(): AccountLinks
    {
        return new RecordingAccountMail();
    }
}
