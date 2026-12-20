<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\AfterResponse\ShutdownWork;
use OrillaCart\Shared\Lifecycle\AfterResponse;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Shared\AfterResponseContract;

/** The site's work after the response, to the same contract as the tests' (TestJobsAfterResponseTest). */
final class ShutdownWorkTest extends AfterResponseContract
{
    private ShutdownWork $work;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->work = new ShutdownWork($this->logger = new MemoryLogger());
    }

    protected function afterResponse(): AfterResponse
    {
        return $this->work;
    }

    /** What the shutdown action runs, but for letting the client go: there is none here. */
    protected function endRequest(): void
    {
        $this->work->runNow();
    }

    protected function logged(): array
    {
        return array_values(array_map(static fn(array $record): string => \is_string($record['context']['key'] ?? null) ? $record['context']['key'] : '', $this->logger->records));
    }
}
