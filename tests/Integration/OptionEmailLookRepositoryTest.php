<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailLookRepository;
use OrillaCart\Tests\Fixtures\Notifications\EmailLookRepositoryContract;
use Psr\Log\NullLogger;

/** The look of the emails as the site keeps it, to the same contract as the tests' (InMemoryEmailLookTest). */
final class OptionEmailLookRepositoryTest extends EmailLookRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionEmailLookRepository::OPTION, null);
        delete_option(OptionEmailLookRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionEmailLookRepository::OPTION) : update_option(OptionEmailLookRepository::OPTION, $this->before, false);
    }

    protected function looks(): EmailLookRepository
    {
        return new OptionEmailLookRepository(new NullLogger());
    }
}
