<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Domain;

/**
 * A job's unique key as its column keeps it: compared byte by byte, so "AB" and "ab" are two. The column would cut a
 * longer one, and two that start alike could be one: it is kept as its hash.
 */
final class JobKey
{
    /** What an id of id() looks like. */
    public const string ID = '/^[0-9a-f]{32}\z/';

    public static function of(string $key): string
    {
        return \strlen($key) > Job::MAX_KEY_LENGTH ? 'sha256:' . hash('sha256', $key) : $key;
    }

    /**
     * The id of the work, in the queue and among the failed jobs: one for each type and key, so the primary key keeps
     * one job of each; a job without a key gets one of its own.
     */
    public static function id(string $type, ?string $key): string
    {
        return $key === null ? bin2hex(random_bytes(16)) : substr(hash('sha256', $type . "\0" . $key), 0, 32);
    }
}
