<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\PlatformProfiles;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\WordPress\OutboundRequests;

/**
 * An agent's profile, fetched as UCP asks a business to: over https only, as every request to an address a
 * stranger names (OutboundRequests: no private, loopback or special-use address, the address checked is the one
 * called, no redirects), at most 128 KiB. Its `ucp` member is kept an hour, at most 16 KiB of it; a profile that
 * could not be read is not asked for again for a minute. A caller has 30 profiles read in ten minutes: any call
 * names one, a search too, and each is a request the shop makes and a row it keeps.
 */
final readonly class HttpPlatformProfiles implements PlatformProfiles
{
    public const int MOST_BYTES = 131072;
    public const string GUARD = 'ucp_profiles';
    private const int MOST_KEPT = 16384;
    private const int KEPT = 3600;
    private const int REFUSED = 60;

    public function __construct(private RateLimiter $limits) {}

    public function fetch(string $url): array
    {
        $key = 'orillacart_ucp_agent_' . md5($url);
        $known = get_transient($key);
        if (\is_array($known) && \is_array($known['ucp'] ?? null)) {
            return self::member($known);
        }
        if ($known === 'unreachable') {
            throw new UcpError(424, 'profile_unreachable', 'Your profile could not be read at ' . $url . '.');
        }
        if ($this->limits->hit(self::GUARD, CallerKeys::network('ip:' . ClientAddress::of($_SERVER))) !== null) {
            throw new UcpError(429, 'rate_limited', 'That was a lot of profiles at once. Wait a little, then try again.');
        }
        $response = OutboundRequests::send($url, ['method' => 'GET', 'timeout' => 5, 'limit_response_size' => self::MOST_BYTES, 'headers' => ['Accept' => 'application/json']]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            set_transient($key, 'unreachable', self::REFUSED);
            throw new UcpError(424, 'profile_unreachable', 'Your profile could not be read at ' . $url . '.');
        }
        $profile = json_decode(wp_remote_retrieve_body($response), true);
        if (!\is_array($profile)) {
            throw new UcpError(422, 'profile_malformed', 'Your profile is not JSON.');
        }
        $member = self::member($profile);
        // The member alone, which is all that is read of it; one too large to keep is read again next time.
        if (\strlen((string) wp_json_encode($member)) <= self::MOST_KEPT) {
            set_transient($key, ['ucp' => $member], self::KEPT);
        }

        return $member;
    }

    /**
     * @param array<mixed> $profile
     *
     * @return array<string, mixed>
     */
    private static function member(array $profile): array
    {
        $ucp = $profile['ucp'] ?? null;
        if (!\is_array($ucp) || !\is_string($ucp['version'] ?? null)) {
            throw new UcpError(422, 'profile_malformed', 'Your profile has no ucp member with its version.');
        }
        $member = [];
        foreach ($ucp as $name => $value) {
            $member[(string) $name] = $value;
        }

        return $member;
    }
}
