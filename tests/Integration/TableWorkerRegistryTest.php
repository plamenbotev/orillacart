<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\WorkerRegistry;
use OrillaCart\Jobs\Infrastructure\Doctrine\JobTables;
use OrillaCart\Jobs\Infrastructure\WordPress\TableWorkerRegistry;
use OrillaCart\Tests\Fixtures\Jobs\WorkerRegistryContract;

/** The registry of workers as the site keeps it, to the same contract as the tests' (MemoryWorkerRegistryTest). */
final class TableWorkerRegistryTest extends WorkerRegistryContract
{
    use ContractInMySql;

    private const array OPTIONS = [TableWorkerRegistry::RESTART, TableWorkerRegistry::CRON, TableWorkerRegistry::LEFT_OUT];

    /** @var array<string, mixed> */
    private array $before = [];

    protected function setUp(): void
    {
        foreach (self::OPTIONS as $option) {
            $this->before[$option] = get_option($option, null);
            delete_option($option);
        }
        $this->clean();
    }

    protected function tearDown(): void
    {
        foreach (self::OPTIONS as $option) {
            $this->before[$option] === null ? delete_option($option) : update_option($option, $this->before[$option], false);
        }
        $this->clean();
    }

    protected function registry(): WorkerRegistry
    {
        return new TableWorkerRegistry(new JobTables($this->entities()), $this->transactions());
    }

    private function clean(): void
    {
        $this->deleteOwn('job_workers', 'name LIKE %s', self::WORKER . '%');
    }
}
