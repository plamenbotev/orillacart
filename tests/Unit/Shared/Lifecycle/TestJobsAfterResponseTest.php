<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Lifecycle;

use OrillaCart\Shared\Lifecycle\AfterResponse;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Shared\AfterResponseContract;

/** The tests' work after the response, to the same contract as WordPress's shutdown (ShutdownWorkTest). */
final class TestJobsAfterResponseTest extends AfterResponseContract
{
    private TestJobs $jobs;

    protected function setUp(): void
    {
        $this->jobs = new TestJobs();
    }

    protected function afterResponse(): AfterResponse
    {
        return $this->jobs;
    }

    protected function endRequest(): void
    {
        $this->jobs->endRequest();
    }

    protected function logged(): array
    {
        return array_values(array_map(static fn(array $record): string => \is_string($record['context']['key'] ?? null) ? $record['context']['key'] : '', $this->jobs->logger->records));
    }
}
