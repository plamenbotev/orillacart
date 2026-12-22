<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Packages\Infrastructure\Database\DatabaseRecordings;
use OrillaCart\Tests\Fixtures\Packages\RecordingsContract;

/** The site's, in MySQL, to the same contract as the tests' own (InMemoryRecordingsTest). */
final class DatabaseRecordingsTest extends RecordingsContract
{
    use ExtensionTablesInMySql;

    protected function recordings(): Recordings
    {
        return new DatabaseRecordings($this->tables());
    }
}
