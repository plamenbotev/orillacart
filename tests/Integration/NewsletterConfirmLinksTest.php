<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Newsletter\Application\ConfirmLinks;
use OrillaCart\Tests\Fixtures\Newsletter\ConfirmLinksContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (RecordingConfirmationsTest). */
final class NewsletterConfirmLinksTest extends ConfirmLinksContract
{
    protected function links(): ConfirmLinks
    {
        return SiteWiring::get(ConfirmLinks::class);
    }
}
