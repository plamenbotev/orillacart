<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\PlatformProfiles;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\WordPress\OutboundRequests;
use OrillaCart\Shared\WordPress\Transients;

/**
 * An agent's profile, fetched as UCP asks a business to: over https only, as every request to an address a
 * stranger names (OutboundRequests: no private, loopback or special-use address, the address checked is the one
 * called, no redirects), at most 128 KiB. Its `ucp` member and its public keys are kept an hour, at most 16 KiB of them; a profile that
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
    private const int MOST_KEYS = 20;

    public function __construct(private RateLimiter $limits) {}

    public function fetch(string $url): array
    {
        return $this->read($url, false)['ucp'];
    }

    public function keys(string $url, bool $anew = false): array
    {
        // A key the kept profile does not have may be a new one: read again, but once a minute for a profile, so
        // signatures with made-up key ids do not make the shop call it for each.
        $asked = 'orillacart_ucp_agent_asked_' . md5($url);
        if ($anew && get_transient($asked) === false) {
            Transients::keep($asked, '1', self::REFUSED);

            return $this->read($url, true)['keys'];
        }

        return $this->read($url, false)['keys'];
    }

    /**
     * @return array{ucp: array<string, mixed>, keys: list<array<string, mixed>>}
     */
    private function read(string $url, bool $anew): array
    {
        $key = 'orillacart_ucp_agent_' . md5($url);
        $known = $anew ? false : get_transient($key);
        if (\is_array($known) && \is_array($known['ucp'] ?? null)) {
            return ['ucp' => self::member($known), 'keys' => self::publicKeys($known)];
        }
        if ($known === 'unreachable') {
            throw new UcpError(424, 'profile_unreachable', 'Your profile could not be read at ' . $url . '.');
        }
        if ($this->limits->hit(self::GUARD, CallerKeys::network('ip:' . ClientAddress::of($_SERVER))) !== null) {
            throw new UcpError(429, 'rate_limited', 'That was a lot of profiles at once. Wait a little, then try again.');
        }
        $response = OutboundRequests::send($url, ['method' => 'GET', 'timeout' => 5, 'limit_response_size' => self::MOST_BYTES, 'headers' => ['Accept' => 'application/json']]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            Transients::keep($key, 'unreachable', self::REFUSED);
            throw new UcpError(424, 'profile_unreachable', 'Your profile could not be read at ' . $url . '.');
        }
        $profile = json_decode(wp_remote_retrieve_body($response), true);
        if (!\is_array($profile)) {
            throw new UcpError(422, 'profile_malformed', 'Your profile is not JSON.');
        }
        $kept = ['ucp' => self::member($profile), 'keys' => self::publicKeys($profile)];
        // The member and the keys alone, which is all that is read of it; one too large to keep is read again next time.
        if (\strlen((string) wp_json_encode($kept)) <= self::MOST_KEPT) {
            Transients::keep($key, $kept, self::KEPT);
        }

        return $kept;
    }

    /**
     * The profile's `keys`, each with the members a public signing key has and no other, written anew: what is not
     * a key of that shape is left out.
     *
     * @param array<mixed> $profile
     *
     * @return list<array<string, mixed>>
     */
    private static function publicKeys(array $profile): array
    {
        $keys = [];
        foreach (\is_array($profile['keys'] ?? null) ? $profile['keys'] : [] as $jwk) {
            if (!\is_array($jwk) || !\is_string($jwk['kid'] ?? null) || $jwk['kid'] === '' || !\is_string($jwk['kty'] ?? null) || \count($keys) >= self::MOST_KEYS) {
                continue;
            }
            $key = [];
            foreach (['kid', 'kty', 'crv', 'x', 'y', 'use', 'alg'] as $member) {
                if (\is_string($jwk[$member] ?? null) && \strlen($jwk[$member]) <= 200) {
                    $key[$member] = $jwk[$member];
                }
            }
            if (\is_array($jwk['key_ops'] ?? null)) {
                $key['key_ops'] = array_values(array_filter($jwk['key_ops'], \is_string(...)));
            }
            $keys[] = $key;
        }

        return $keys;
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
