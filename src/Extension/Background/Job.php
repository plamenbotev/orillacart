<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/**
 * On a public method of a class given to Registry::add(): work for later, pushed by this name (Jobs::push). It runs in
 * the shop's queue, outside anyone's request; when it throws it is tried again, five times over about an hour and a
 * half, then waits among the failed jobs; when it throws GiveUp it fails at once. So it may run twice: make a second
 * run do no harm. Since version 40.
 *
 *     #[Job('bookings_remind', shows: ['booking'])]
 *     public function remind(int $booking, string $email): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Job
{
    /**
     * @param string       $name       unique in the shop, so start it with the add-on's: lowercase letters, digits and
     *                                 underscores, up to 40
     * @param list<string> $shows      the parameters of the method whose values the jobs screen may show, where staff
     *                                 who may only look read them: ids and figures, never an address, a name or a key.
     *                                 None is shown unless it is named here. Since version 42
     * @param bool         $keepFailed false for a job that holds what the shop was asked to forget: failed for good, it
     *                                 is dropped and only the log says so, without what it was given. The erasure of a
     *                                 person takes back waiting jobs that name them, but not such a one. Since version 42
     */
    public function __construct(
        public string $name,
        public array $shows = [],
        public bool $keepFailed = true,
    ) {}
}
