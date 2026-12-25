<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\FailuresContract;

/** The site's, in MySQL, to the same contract as the tests' own (InMemoryFailuresTest). */
final class DatabaseFailuresTest extends FailuresContract
{
    use ExtensionTablesInMySql;

    protected function failures(): Failures
    {
        return new DatabaseFailures($this->tables());
    }
}
