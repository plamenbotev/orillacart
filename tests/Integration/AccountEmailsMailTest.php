<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Tests\Fixtures\Customers\AccountMailContract;

/** The site's side, as config/services.php wires it (on its outbox and WordPress's mail, caught), to the same contract as the tests' (RecordingAccountMailTest). */
final class AccountEmailsMailTest extends AccountMailContract
{
    use CaughtMail;

    protected function mail(): AccountMail
    {
        return SiteWiring::get(AccountMail::class);
    }
}
