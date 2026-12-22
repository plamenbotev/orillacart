<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRecordings;
use OrillaCartExtensions\Tests\Fixtures\Packages\RecordingsContract;

/** The site's, in MySQL, to the same contract as the tests' own (InMemoryRecordingsTest). */
final class DatabaseRecordingsTest extends RecordingsContract
{
    use ExtensionTablesInMySql;

    protected function recordings(): Recordings
    {
        return new DatabaseRecordings($this->tables());
    }
}
