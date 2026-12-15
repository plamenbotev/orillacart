<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The shop's own signing key (PLAN 672): an ES256 key pair, made the first time the shop's profile is asked for
 * while it sells through agents. The public half is in the profile's `keys` (a JWK set), where agents find it to
 * check what the shop signs; the private half is kept sealed. Rotating makes a new key and goes on publishing the
 * one before it for a week, so what was signed with it shortly before still checks.
 *
 * @phpstan-import-type KeptKey from SigningKeyStore
 */
final readonly class ShopSigningKeys
{
    /** How long a key that was replaced stays in the profile. */
    public const string PUBLISHED_AFTER = 'P7D';

    public function __construct(
        private SigningKeyStore $store,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    /**
     * The public keys for the profile, the one the shop signs with first. A shop without a key gets one here, and
     * so does one whose key can no longer be opened (the site's salts changed).
     *
     * @return list<array<string, string>>
     */
    public function published(): array
    {
        $keys = $this->store->all();
        if (self::current($keys) === null) {
            $made = $this->make();
            if ($made !== null) {
                $keys = $this->kept([$made, ...$this->retired($keys)], $keys === []);
            }
        }
        $since = $this->clock->now()->sub(new \DateInterval(self::PUBLISHED_AFTER))->getTimestamp();

        return array_values(array_map(
            static fn(array $key): array => $key['jwk'],
            array_filter($keys, static fn(array $key): bool => $key['retired'] === null || $key['retired'] > $since),
        ));
    }

    /**
     * What a request of the shop's carries to be known as the shop's (RFC 9421, as UCP asks): Content-Digest of
     * the body, and Signature-Input and Signature over the method, the address, the digest, Content-Type and
     * UCP-Agent, with the key the profile publishes first.
     *
     * @param array<string, string> $headers the request's own; those UCP asks to be covered are
     *
     * @return array<string, string>|null null when the shop has no key it can sign with
     */
    public function signed(string $method, string $url, array $headers, string $body): ?array
    {
        $this->published();
        $key = self::current($this->store->all());
        $host = parse_url($url, \PHP_URL_HOST);
        if ($key === null || !\is_string($host) || $host === '') {
            return null;
        }
        $port = parse_url($url, \PHP_URL_PORT);
        $path = parse_url($url, \PHP_URL_PATH);
        $query = parse_url($url, \PHP_URL_QUERY);
        $lower = array_change_key_case($headers) + ['content-digest' => 'sha-256=:' . base64_encode(hash('sha256', $body, true)) . ':'];
        $values = [
            '@method' => strtoupper($method),
            '@authority' => strtolower($host) . (\is_int($port) && $port !== 443 ? ':' . $port : ''),
            '@path' => \is_string($path) && $path !== '' ? $path : '/',
        ] + (\is_string($query) && $query !== '' ? ['@query' => '?' . $query] : []) + array_intersect_key(['content-digest' => $lower['content-digest']] + $lower, ['content-digest' => true, 'content-type' => true, 'ucp-agent' => true]);
        $stated = '(' . implode(' ', array_map(static fn(string $component): string => '"' . $component . '"', array_keys($values))) . ');created=' . $this->clock->now()->getTimestamp() . ';keyid="' . $key['kid'] . '"';
        $lines = [];
        foreach ($values as $component => $value) {
            if (preg_match('/[\r\n]/', $value) === 1) {
                return null;
            }
            $lines[] = '"' . $component . '": ' . $value;
        }
        $lines[] = '"@signature-params": ' . $stated;
        $signature = openssl_sign(implode("\n", $lines), $der, $key['private'], \OPENSSL_ALGO_SHA256) && \is_string($der) ? self::plain($der) : null;
        if ($signature === null) {
            $this->logger->warning('The shop could not sign with its key for agents ({kid}).', ['kid' => $key['kid']]);

            return null;
        }

        return ['Content-Digest' => $lower['content-digest'], 'Signature-Input' => 'sig1=' . $stated, 'Signature' => 'sig1=:' . base64_encode($signature) . ':'];
    }

    /**
     * A new key from now on; the one before stays published for a week.
     *
     * @return string|null the new key's id; null when this server cannot make one
     */
    public function rotate(): ?string
    {
        $made = $this->make();
        if ($made === null) {
            return null;
        }
        $keys = $this->store->all();
        $this->kept([$made, ...$this->retired($keys)], $keys === []);

        return $made['kid'];
    }

    /**
     * @param list<KeptKey> $keys
     *
     * @return KeptKey|null the key the shop signs with
     */
    private static function current(array $keys): ?array
    {
        foreach ($keys as $key) {
            if ($key['retired'] === null && $key['private'] !== '') {
                return $key;
            }
        }

        return null;
    }

    /**
     * The keys as they are once another replaces them: each retired now unless it was before, and those out of
     * the profile for good left out.
     *
     * @param list<KeptKey> $keys
     *
     * @return list<KeptKey>
     */
    private function retired(array $keys): array
    {
        $now = $this->clock->now()->getTimestamp();
        $since = $this->clock->now()->sub(new \DateInterval(self::PUBLISHED_AFTER))->getTimestamp();
        $retired = [];
        foreach ($keys as $key) {
            $key['retired'] ??= $now;
            if ($key['retired'] > $since) {
                $retired[] = $key;
            }
        }

        return $retired;
    }

    /**
     * @param list<KeptKey> $keys
     *
     * @return list<KeptKey> the keys the shop has after keeping these: another request's, when it kept the first at
     *                       the same moment
     */
    private function kept(array $keys, bool $first): array
    {
        if ($first && !$this->store->begin($keys)) {
            return $this->store->all();
        }
        if (!$first) {
            $this->store->replace($keys);
        }

        return $keys;
    }

    /**
     * An ES256 signature as RFC 9421 writes it, the two numbers side by side, from the way OpenSSL writes it (DER:
     * a sequence of two integers).
     */
    private static function plain(string $der): ?string
    {
        if (\strlen($der) < 8 || \strlen($der) > 72 || $der[0] !== "\x30" || \ord($der[1]) !== \strlen($der) - 2) {
            return null;
        }
        $at = 2;
        $numbers = '';
        for ($number = 0; $number < 2; ++$number) {
            if (substr($der, $at, 1) !== "\x02" || $at + 2 > \strlen($der)) {
                return null;
            }
            $length = \ord($der[$at + 1]);
            $digits = ltrim(substr($der, $at + 2, $length), "\0");
            if ($at + 2 + $length > \strlen($der) || \strlen($digits) > 32) {
                return null;
            }
            $numbers .= str_pad($digits, 32, "\0", \STR_PAD_LEFT);
            $at += 2 + $length;
        }

        return $at === \strlen($der) ? $numbers : null;
    }

    /** @return KeptKey|null */
    private function make(): ?array
    {
        if (!\function_exists('openssl_pkey_new')) {
            $this->logger->warning('The shop cannot make its signing key for agents: PHP has no OpenSSL here. Its profile publishes none until it has.');

            return null;
        }
        $pair = openssl_pkey_new(['ec' => ['curve_name' => 'prime256v1'], 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        $details = $pair === false ? false : openssl_pkey_get_details($pair);
        $point = \is_array($details) && \is_array($details['ec'] ?? null) ? $details['ec'] : [];
        if ($pair === false || !openssl_pkey_export($pair, $pem) || !\is_string($pem) || !\is_string($point['x'] ?? null) || !\is_string($point['y'] ?? null)) {
            $errors = [];
            while (($error = openssl_error_string()) !== false) {
                $errors[] = $error;
            }
            $this->logger->warning('The shop could not make its signing key for agents: {errors}', ['errors' => implode('; ', $errors)]);

            return null;
        }
        $member = static fn(string $bytes): string => rtrim(strtr(base64_encode(str_pad($bytes, 32, "\0", \STR_PAD_LEFT)), '+/', '-_'), '=');
        $kid = 'shop-' . $this->clock->now()->format('Y-m-d') . '-' . bin2hex(random_bytes(4));

        return [
            'kid' => $kid,
            'jwk' => ['kid' => $kid, 'kty' => 'EC', 'crv' => 'P-256', 'x' => $member($point['x']), 'y' => $member($point['y']), 'use' => 'sig', 'alg' => 'ES256'],
            'private' => $pem,
            'created' => $this->clock->now()->getTimestamp(),
            'retired' => null,
        ];
    }
}
