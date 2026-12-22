<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRunLog;
use OrillaCartExtensions\Tests\Fixtures\Packages\RunLogContract;

/** The tests' own, to the same contract as the database's (DatabaseRunLogTest). */
final class InMemoryRunLogTest extends RunLogContract
{
    private ?InMemoryRunLog $runs = null;

    protected function runs(): RunLog
    {
        return $this->runs ??= new InMemoryRunLog();
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $work();
    }
}
