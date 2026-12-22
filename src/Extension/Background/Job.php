<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/**
 * On a public method of a class given to Registry::add(): work for later, pushed by this name (Jobs::push). It runs in
 * the shop's queue, outside anyone's request; when it throws it is tried again, five times over about an hour and a
 * half, then waits among the failed jobs. So it may run twice: make a second run do no harm. Since version 40.
 *
 *     #[Job('bookings_remind')]
 *     public function remind(int $booking): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Job
{
    /** @param string $name unique in the shop, so start it with the add-on's: lowercase letters, digits and underscores, up to 40 */
    public function __construct(public string $name) {}
}
