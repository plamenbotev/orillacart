<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Tests\Fixtures\Packages\InMemoryRecordings;
use OrillaCart\Tests\Fixtures\Packages\RecordingsContract;

/** The tests' own, to the same contract as the database's (DatabaseRecordingsTest). */
final class InMemoryRecordingsTest extends RecordingsContract
{
    private ?InMemoryRecordings $recordings = null;

    protected function recordings(): Recordings
    {
        return $this->recordings ??= new InMemoryRecordings();
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $work();
    }
}
