<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/** The shop's queue, for the add-ons' own jobs (Job). Since version 40. */
interface Jobs
{
    /**
     * Runs the job later, in the background. Pushed while the shop saves something, it waits only if that is saved.
     *
     * @param string $job the name its method gives (Job)
     * @param list<mixed> $arguments what the method takes, in order: numbers, texts, true or false, null, and lists
     *                               of them, at most 128 KB as JSON. Give ids and look the rest up when it runs
     * @param \DateTimeImmutable|null $at not before then
     * @param string|null $key one waiting job for each key, up to 100 characters: pushed again it takes the newer
     *                         arguments and the sooner time. One that runs now is run again after it, at the time
     *                         given: so a job may push itself for later
     *
     * @throws \LogicException for a job no add-on has, or arguments the queue cannot keep
     */
    public function push(string $job, array $arguments = [], ?\DateTimeImmutable $at = null, ?string $key = null): void;

    /** Takes back the waiting job of this key, unless it runs now; whether there was one. */
    public function cancel(string $job, string $key): bool;

    /**
     * Takes back every job of this name that was given this value for this parameter of its method, waiting or failed,
     * as when what they are about is deleted; how many. One that runs now is not tried again.
     * Since version 42.
     *
     *     $registry->jobs()->forget('bookings_remind', 'booking', 12);
     *
     * @throws \LogicException for a job no add-on has, or a parameter its method does not take
     */
    public function forget(string $job, string $parameter, int|string $value): int;

    /**
     * As forget(), for the jobs that were given all of these: each by the name of its parameter, a list or a map by the
     * parts of it that are here. Since version 54.
     *
     *     $registry->jobs()->forgetWith('crm_tell', ['service' => 'mail', 'contact' => ['email' => $email]]);
     *
     * @param non-empty-array<string, mixed> $given
     *
     * @throws \LogicException for a job no add-on has, or a parameter its method does not take
     */
    public function forgetWith(string $job, array $given): int;
}
