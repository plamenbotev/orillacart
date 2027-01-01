<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application\Dto;

/**
 * How a job went, as its handler says.
 */
final readonly class JobOutcome
{
    private const string DONE = 'done';
    private const string RESCHEDULE = 'reschedule';
    private const string NEXT = 'next';
    private const string RETRY = 'retry';
    private const string FAIL = 'fail';

    /** @param array<string, mixed> $payload */
    private function __construct(
        public string $kind,
        public ?\DateTimeImmutable $at = null,
        public string $error = '',
        public array $payload = [],
    ) {}

    public static function done(): self
    {
        return new self(self::DONE);
    }

    /** Done for now, and due again then. */
    public static function reschedule(\DateTimeImmutable $at): self
    {
        return new self(self::RESCHEDULE, $at);
    }

    /**
     * This step is done, and the job goes on with the next: how work in steps keeps its place. A job pushed again
     * meanwhile starts from what was pushed instead, so a step never takes the place of what the shop asked for.
     *
     * @param array<string, mixed> $payload what the next step is given
     */
    public static function next(array $payload): self
    {
        return new self(self::NEXT, payload: $payload);
    }

    /** Try again later, after the handler's wait, while attempts last. */
    public static function retry(string $error): self
    {
        return new self(self::RETRY, null, $error);
    }

    /** Give up at once: trying again cannot help, as when the order is gone. */
    public static function fail(string $error): self
    {
        return new self(self::FAIL, null, $error);
    }

    public function isDone(): bool
    {
        return $this->kind === self::DONE;
    }

    public function isRescheduled(): bool
    {
        return $this->kind === self::RESCHEDULE;
    }

    public function isNext(): bool
    {
        return $this->kind === self::NEXT;
    }

    public function isRetry(): bool
    {
        return $this->kind === self::RETRY;
    }

    public function isFailure(): bool
    {
        return $this->kind === self::FAIL;
    }
}
