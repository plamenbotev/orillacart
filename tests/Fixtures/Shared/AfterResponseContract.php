<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Lifecycle\AfterResponse;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of work for the end of the request does, WordPress's shutdown and the tests' alike (PLAN 1160):
 * the work waits for the end, runs once per key in the order it was deferred, a failure of one is logged and keeps
 * none of the others from running, and work deferred while the work runs is left for later.
 */
abstract class AfterResponseContract extends TestCase
{
    /** @var list<string> what ran, in order */
    private array $ran = [];

    abstract protected function afterResponse(): AfterResponse;

    /** The request ends: what waited runs. */
    abstract protected function endRequest(): void;

    /** @return list<string> the failures logged, by their key */
    abstract protected function logged(): array;

    public function testWorkWaitsForTheEndAndRunsOncePerKeyInOrder(): void
    {
        $after = $this->afterResponse();
        $after->defer('index', function (): void {
            $this->ran[] = 'index';
        });
        $after->defer('cache', function (): void {
            $this->ran[] = 'cache';
        });
        $after->defer('index', function (): void {
            $this->ran[] = 'index again';
        });
        self::assertSame([], $this->ran, 'not before the end');

        $this->endRequest();
        self::assertSame(['index', 'cache'], $this->ran, 'the first of each key, in order');
    }

    public function testAFailureIsLoggedAndTheRestStillRuns(): void
    {
        $after = $this->afterResponse();
        $after->defer('broken', static fn() => throw new \RuntimeException('down'));
        $after->defer('cache', function (): void {
            $this->ran[] = 'cache';
        });

        $this->endRequest();
        self::assertSame(['cache'], $this->ran, 'the rest still runs');
        self::assertSame(['broken'], $this->logged(), 'the failure is logged, not thrown');
    }

    public function testWorkDeferredByTheWorkIsLeftForLater(): void
    {
        $after = $this->afterResponse();
        $after->defer('first', function () use ($after): void {
            $this->ran[] = 'first';
            $after->defer('pushed', function (): void {
                $this->ran[] = 'pushed';
            });
        });

        $this->endRequest();
        self::assertSame(['first'], $this->ran, 'work that pushes work cannot keep the request going');
    }
}
