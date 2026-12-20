<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Newsletter;

use OrillaCart\Newsletter\Application\ConfirmLinks;
use OrillaCart\Tests\Fixtures\Newsletter\ConfirmLinksContract;
use OrillaCart\Tests\Fixtures\Newsletter\RecordingConfirmations;

/** The tests' side, to the same contract as the site's (NewsletterConfirmLinksTest). */
final class RecordingConfirmationsTest extends ConfirmLinksContract
{
    protected function links(): ConfirmLinks
    {
        return new RecordingConfirmations();
    }
}
