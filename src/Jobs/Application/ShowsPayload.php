<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * A job type whose payload the jobs screens may show (PLAN 1148, 1163). Those screens are open to staff who may only
 * see the settings, so a payload is shown only as its handler allows: the parts that are ids, figures and words of
 * the shop's own, never an address, a name, a code or a link's token. The payload and the unique key of a type that
 * does not say so are left out there; what the job is for (JobHandler::describe()) is always shown, and so holds
 * nothing personal either. Every handler of the shop's says it (JobsShowPayloadTest); an add-on's that does not
 * shows nothing.
 */
interface ShowsPayload
{
    /**
     * The part of a payload of this type that holds nothing personal and nothing secret: an allow-list of its keys.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function shownPayload(array $payload): array;

    /** The job's unique key as the screens may show it, or the part of it that is plain; null leaves it out. */
    public function shownKey(string $uniqueKey): ?string;
}
