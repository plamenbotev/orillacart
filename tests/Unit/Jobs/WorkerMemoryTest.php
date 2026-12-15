<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Jobs\Application\WorkerMemory;
use PHPUnit\Framework\TestCase;

/** PLAN 1024: a worker stops before PHP would kill it, whatever --memory asks for. */
final class WorkerMemoryTest extends TestCase
{
    private const int MB = 1024 * 1024;

    public function testTheWorkerStopsBelowPhpsOwnLimit(): void
    {
        self::assertSame(107374180, WorkerMemory::limit(256 * self::MB, '128M'), 'four fifths of 128 MB, not the 256 asked for');
        self::assertSame(256 * self::MB, WorkerMemory::limit(256 * self::MB, '1G'), 'what was asked for, where PHP allows more');
        self::assertSame(64 * self::MB, WorkerMemory::limit(64 * self::MB, '128m'));
        self::assertSame(80, WorkerMemory::limit(256 * self::MB, '100'), 'a limit in bytes');
    }

    public function testTheWorkerAsksPhpForRoomWhenItHasTooLittle(): void
    {
        self::assertSame(320 * self::MB, WorkerMemory::wanted(256 * self::MB, '128M'), 'a quarter above what the worker may use');
        self::assertNull(WorkerMemory::wanted(256 * self::MB, '512M'), 'enough already');
        self::assertNull(WorkerMemory::wanted(256 * self::MB, '-1'), 'no limit to raise');
    }

    public function testWithoutALimitOfPhpsTheWorkersOwnStands(): void
    {
        self::assertSame(256 * self::MB, WorkerMemory::limit(256 * self::MB, '-1'));
        self::assertSame(256 * self::MB, WorkerMemory::limit(256 * self::MB, ''));
        self::assertSame(256 * self::MB, WorkerMemory::limit(256 * self::MB, 'plenty'));
    }
}
