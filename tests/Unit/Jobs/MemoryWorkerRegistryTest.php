<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\WorkerRegistry;
use OrillaCart\Tests\Fixtures\Jobs\MemoryWorkerRegistry;
use OrillaCart\Tests\Fixtures\Jobs\WorkerRegistryContract;

/** The tests' registry of workers, to the same contract as the site's (TableWorkerRegistryTest). */
final class MemoryWorkerRegistryTest extends WorkerRegistryContract
{
    private MemoryWorkerRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new MemoryWorkerRegistry();
    }

    protected function registry(): WorkerRegistry
    {
        return $this->registry;
    }
}
