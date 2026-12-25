<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Tests\Fixtures\Packages\FailuresContract;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;

/** The tests' own, to the same contract as the database's (DatabaseFailuresTest). */
final class InMemoryFailuresTest extends FailuresContract
{
    private ?InMemoryFailures $failures = null;

    protected function failures(): Failures
    {
        return $this->failures ??= new InMemoryFailures();
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $work();
    }
}
