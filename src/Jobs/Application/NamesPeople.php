<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * A job type whose payload holds people's emails, and where in it they are: a failed job of a person erased is found by
 * what its own handler says of it, never by looking for the address in its text. A type that names a person only by an
 * order or an account needs none of this: what the id leads to is erased.
 */
interface NamesPeople
{
    /**
     * @param array<string, mixed> $payload
     *
     * @return list<mixed> what stands where an email does
     */
    public static function emailsIn(array $payload): array;
}
