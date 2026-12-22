<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Infrastructure\Database\DatabaseRunLog;
use OrillaCart\Tests\Fixtures\Packages\RunLogContract;

/** The site's, in MySQL, to the same contract as the tests' own (InMemoryRunLogTest). */
final class DatabaseRunLogTest extends RunLogContract
{
    use ExtensionTablesInMySql;

    protected function runs(): RunLog
    {
        return new DatabaseRunLog($this->tables());
    }
}
