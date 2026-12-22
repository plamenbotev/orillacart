<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRunLog;
use OrillaCartExtensions\Tests\Fixtures\Packages\RunLogContract;

/** The site's, in MySQL, to the same contract as the tests' own (InMemoryRunLogTest). */
final class DatabaseRunLogTest extends RunLogContract
{
    use ExtensionTablesInMySql;

    protected function runs(): RunLog
    {
        return new DatabaseRunLog($this->tables());
    }
}
