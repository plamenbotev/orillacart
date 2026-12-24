<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Tests\Fixtures\Notifications\EmailLookRepositoryContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEmailLook;

/** The tests' look of the emails, to the same contract as the site's (OptionEmailLookRepositoryTest). */
final class InMemoryEmailLookTest extends EmailLookRepositoryContract
{
    protected function looks(): EmailLookRepository
    {
        return new InMemoryEmailLook();
    }
}
