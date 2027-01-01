<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Customers\Application\FinishErasure;
use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\NamesPeople;
use OrillaCart\Jobs\Infrastructure\Privacy\ForgetErasedCustomers;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;

/** PLAN 1435: a failed job is a person's where its handler says so, and nowhere else. */
final class ForgetErasedCustomersTest extends TestCase
{
    public function testAFailedJobIsForgottenWhereItsHandlerSaysTheEmailIs(): void
    {
        $jobs = new TestJobs();
        $jobs->with(new class implements JobHandler, NamesPeople {
            public static function type(): string
            {
                return 'test.confirm';
            }

            public static function queue(): string
            {
                return 'mail';
            }

            public static function emailsIn(array $payload): array
            {
                return [$payload['to'] ?? null];
            }

            public function maxAttempts(): int
            {
                return 1;
            }

            public function retryAfter(int $attempt): int
            {
                return 1;
            }

            public function lockSeconds(): int
            {
                return 1;
            }

            public function handle(QueuedJob $job): ?JobOutcome
            {
                return null;
            }

            public function describe(array $payload, ?string $uniqueKey): string
            {
                return 'A confirmation';
            }
        });
        $failed = $jobs->queue->failed;
        foreach ([['test.confirm', ['to' => ' ZOË@example.com']], ['test.confirm', ['to' => 'joann@example.com', 'note' => 'for zoë@example.com']], ['test.gone', ['to' => 'zoë@example.com']]] as [$type, $payload]) {
            $failed->add(new FailedJobView('0', 'mail', $type, null, $payload, 'No answer', 1, '2030-01-01T00:00:00+00:00'));
        }

        $jobs->jobs->push('test.confirm', ['to' => 'Zoë@example.com']);
        $jobs->jobs->push('test.confirm', ['to' => 'joann@example.com']);
        $jobs->with(new \ReflectionClass(FinishErasure::class)->newInstanceWithoutConstructor());
        $jobs->jobs->push(FinishErasure::TYPE, ['email' => 'zoë@example.com']);

        new ForgetErasedCustomers($failed, $jobs->queue, $jobs)->erasedPerson('zoë@Example.com');

        self::assertSame([['to' => 'joann@example.com'], ['email' => 'zoë@example.com']], array_column($jobs->queue->jobs, 'payload'), 'one waiting could fail later and be kept (PLAN 1563); the job that erases them stays');

        self::assertSame(['joann@example.com'], array_map(static fn(FailedJobView $job): mixed => $job->payload['to'], $failed->list('test.confirm', 10)));
        self::assertSame(1, $failed->count('test.gone'), 'one whose type nobody handles says nothing of people');
        new ForgetErasedCustomers($failed, $jobs->queue, $jobs)->erasedPerson(' ');
        self::assertSame(1, $failed->count('test.confirm'));
    }
}
