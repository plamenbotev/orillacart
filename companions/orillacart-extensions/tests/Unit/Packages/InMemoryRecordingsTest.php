<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRecordings;
use OrillaCartExtensions\Tests\Fixtures\Packages\RecordingsContract;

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
