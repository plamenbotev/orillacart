<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\Doctrine;

use OrillaCart\Jobs\Application\Dto\NewJob;
use OrillaCart\Jobs\Domain\JobKey;

/**
 * One thing a transaction does to the keyed jobs, gathered until its end: a job pushed, or the pushed ones before it
 * taken back.
 */
final readonly class QueueChange
{
    /**
     * @param \DateTimeImmutable|null $at when it was pushed
     * @param (\Closure(NewJob): bool)|null    $takesBack which of those pushed before it
     */
    private function __construct(
        public ?NewJob $pushed,
        public ?\DateTimeImmutable $at,
        public ?\Closure $takesBack,
    ) {}

    public static function push(NewJob $job, \DateTimeImmutable $now): self
    {
        return new self($job, $now, null);
    }

    /** @param \Closure(NewJob): bool $which */
    public static function takeBack(\Closure $which): self
    {
        return new self(null, null, $which);
    }

    /**
     * When the last of them was pushed.
     *
     * @param list<mixed> $changes
     */
    public static function at(array $changes): ?\DateTimeImmutable
    {
        $moments = array_filter(array_map(static fn(mixed $change): ?\DateTimeImmutable => $change instanceof self ? $change->at : null, $changes));

        return $moments === [] ? null : max($moments);
    }

    /**
     * The jobs the changes come to, one for each type and key, as they were pushed: of a job pushed twice what was pushed last, at the sooner of the two times.
     *
     * @param list<mixed> $changes
     *
     * @return array<string, NewJob> by id
     */
    public static function jobs(array $changes): array
    {
        $jobs = [];
        foreach ($changes as $change) {
            if (!$change instanceof self) {
                continue;
            }
            if ($change->takesBack !== null) {
                $takesBack = $change->takesBack;
                $jobs = array_filter($jobs, static fn(NewJob $job): bool => !$takesBack($job));
            }
            $job = $change->pushed;
            if ($job !== null) {
                $name = JobKey::id($job->type, $job->uniqueKey);
                $jobs[$name] = new NewJob($job->queue, $job->type, $job->payload, $job->uniqueKey, min($job->availableAt, $jobs[$name]->availableAt ?? $job->availableAt));
            }
        }
        return $jobs;
    }
}
