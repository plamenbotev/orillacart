<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Jobs;

use OrillaCart\Jobs\Application\JobContext;
use PHPUnit\Framework\TestCase;

/**
 * What every place jobs run in does, the site's and the tests' alike (PLAN 1160): the work runs once and its answer
 * is given back; what it throws reaches the caller as it was thrown; and work run inside other work runs as well.
 */
abstract class JobContextContract extends TestCase
{
    abstract protected function context(): JobContext;

    public function testTheWorkRunsOnceAndItsAnswerIsGivenBack(): void
    {
        $runs = 0;
        $answer = $this->context()->run(static function () use (&$runs): array {
            ++$runs;

            return ['done' => true];
        });

        self::assertSame([1, ['done' => true]], [$runs, $answer]);
    }

    public function testWhatTheWorkThrowsReachesTheCaller(): void
    {
        $thrown = new \RuntimeException('The job failed.');

        $caught = null;
        try {
            $this->context()->run(static fn(): never => throw $thrown);
        } catch (\RuntimeException $e) {
            $caught = $e;
        }
        self::assertSame($thrown, $caught, 'as it was thrown');
        self::assertSame('again', $this->context()->run(static fn(): string => 'again'), 'and the next work runs');
    }

    public function testWorkRunInsideOtherWorkRuns(): void
    {
        $context = $this->context();

        self::assertSame('inner outer', $context->run(static fn(): string => $context->run(static fn(): string => 'inner') . ' outer'));
    }
}
