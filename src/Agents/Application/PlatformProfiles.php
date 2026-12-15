<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/** The profile an agent names in UCP-Agent, fetched safely and kept a while. */
interface PlatformProfiles
{
    /**
     * @return array<string, mixed> the profile's `ucp` member
     *
     * @throws UcpError 424 profile_unreachable, 422 profile_malformed
     */
    public function fetch(string $url): array;

    /**
     * The public keys the profile publishes (its top-level `keys`, a JWK set), for checking what the agent signed.
     *
     * @param bool $anew read the profile again, for a key it may have added since: done at most once a minute for
     *                   a profile, whoever asks; otherwise the keys kept are given
     *
     * @return list<array<string, mixed>>
     *
     * @throws UcpError 424 profile_unreachable, 422 profile_malformed
     */
    public function keys(string $url, bool $anew = false): array;
}
