<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * A change by its idempotency key: claimed by the one request that runs it, then its answer, for a day, so a retry
 * gets the same answer and two sent at once never both run (PLAN 1011).
 */
interface IdempotentAnswers
{
    /** How long a claim waits for its answer before a retry may run the change itself: an interrupted request. */
    public const int CLAIM_SECONDS = 60;

    /**
     * Claims the key for this request, in one step the database decides. Null when it is this request's to run;
     * else what is known of the request that has it: its body's fingerprint, and its answer once there is one.
     *
     * @return array{body: string, answer: array{status: int, body: array<string, mixed>}|null}|null
     */
    public function claim(string $key, string $body): ?array;

    /** @param array{status: int, body: array<string, mixed>} $answer */
    public function keep(string $key, string $body, array $answer): void;

    /** The claim given back: the change did not happen, and a retry may run it. */
    public function release(string $key): void;
}
