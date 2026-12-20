<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\JobContext;
use OrillaCart\Tests\Fixtures\Jobs\JobContextContract;
use OrillaCart\Tests\Fixtures\Jobs\PlainJobContext;

/** The tests' place jobs run in, to the same contract as the site's (WordPressJobContextTest). */
final class PlainJobContextTest extends JobContextContract
{
    protected function context(): JobContext
    {
        return new PlainJobContext();
    }
}
