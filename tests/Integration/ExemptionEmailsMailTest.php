<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Tax\Application\ExemptionMail;
use OrillaCart\Tests\Fixtures\Tax\ExemptionMailContract;

/** The site's side, as config/services.php wires it (on its outbox and WordPress's mail, caught), to the same contract as the tests' (RecordingExemptionMailTest). */
final class ExemptionEmailsMailTest extends ExemptionMailContract
{
    use CaughtMail;

    protected function mail(): ExemptionMail
    {
        return SiteWiring::get(ExemptionMail::class);
    }
}
