<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

/**
 * An agent's platform with a signing key of its own (ES256, ES384 or Ed25519): its public key as its profile
 * publishes it, and the fields it adds to a request it signs (RFC 9421, as UCP asks).
 */
final class SigningAgent
{
    private const array CURVES = ['P-256' => ['prime256v1', 'sha256', 32], 'P-384' => ['secp384r1', 'sha384', 48]];

    /** When its signatures say they were made (created); null for now. */
    public ?int $at = null;
    /** Whether its signatures leave out when they were made, as the shop refuses. */
    public bool $undated = false;

    private ?\OpenSSLAsymmetricKey $ec = null;
    /** @var array{string, string, int} the curve's name for OpenSSL, its hash, and a number's bytes */
    private array $ecdsa = ['', '', 0];
    /** @var non-empty-string|null */
    private ?string $ed = null;

    /** @param 'P-256'|'P-384'|'Ed25519' $curve */
    public function __construct(public readonly string $keyId = 'platform-2026', private readonly string $curve = 'P-256')
    {
        if ($curve === 'Ed25519') {
            $this->ed = sodium_crypto_sign_keypair();

            return;
        }
        $this->ecdsa = self::CURVES[$curve];
        $key = openssl_pkey_new(['ec' => ['curve_name' => $this->ecdsa[0]], 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        \assert($key instanceof \OpenSSLAsymmetricKey);
        $this->ec = $key;
    }

    /** @return array<string, string> the public key, as the profile's `keys` lists it */
    public function jwk(): array
    {
        if ($this->ed !== null) {
            return ['kid' => $this->keyId, 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => self::url(sodium_crypto_sign_publickey($this->ed)), 'use' => 'sig'];
        }
        \assert($this->ec !== null);
        $details = openssl_pkey_get_details($this->ec);
        \assert(\is_array($details) && \is_array($details['ec'] ?? null) && \is_string($details['ec']['x'] ?? null) && \is_string($details['ec']['y'] ?? null));
        $bytes = $this->ecdsa[2];

        return ['kid' => $this->keyId, 'kty' => 'EC', 'crv' => $this->curve, 'x' => self::url(str_pad($details['ec']['x'], $bytes, "\0", \STR_PAD_LEFT)), 'y' => self::url(str_pad($details['ec']['y'], $bytes, "\0", \STR_PAD_LEFT)), 'use' => 'sig'];
    }

    /**
     * The fields a signed request carries besides its own: Content-Digest for a body, Signature-Input, Signature.
     *
     * @param string                $target  the path and query, as sent
     * @param array<string, string> $headers the request's own, which are covered when UCP asks (and Content-Type)
     * @param list<string>|null     $cover   what to cover in place of what UCP asks
     *
     * @return array<string, string>
     */
    public function sign(string $method, string $authority, string $target, array $headers, string $body, ?array $cover = null, string $parameters = ''): array
    {
        [$path, $query] = explode('?', $target, 2) + [1 => ''];
        $lower = array_change_key_case($headers);
        $added = [];
        if ($body !== '') {
            $added['Content-Digest'] = 'sha-256=:' . base64_encode(hash('sha256', $body, true)) . ':';
            $lower['content-digest'] = $added['Content-Digest'];
        }
        $components = $cover ?? array_merge(
            ['@method', '@authority', '@path'],
            $query === '' ? [] : ['@query'],
            $body === '' ? [] : ['content-digest', 'content-type'],
            array_values(array_intersect(['ucp-agent', 'signature-agent', 'idempotency-key'], array_keys($lower))),
        );
        if (!$this->undated && !str_contains($parameters, ';created=')) {
            $parameters = ';created=' . ($this->at ?? time()) . $parameters;
        }
        $stated = '(' . implode(' ', array_map(static fn(string $component): string => '"' . $component . '"', $components)) . ');keyid="' . $this->keyId . '"' . $parameters;
        $lines = [];
        foreach ($components as $component) {
            $lines[] = '"' . $component . '": ' . match ($component) {
                '@method' => $method,
                '@authority' => strtolower($authority),
                '@path' => $path,
                '@query' => '?' . $query,
                default => $lower[$component] ?? '',
            };
        }
        $lines[] = '"@signature-params": ' . $stated;

        return $added + ['Signature-Input' => 'sig1=' . $stated, 'Signature' => 'sig1=:' . base64_encode($this->signature(implode("\n", $lines))) . ':'];
    }

    /**
     * The fields of a request signed the Web Bot Auth way: Signature-Agent, and a signature tagged `web-bot-auth`
     * whose key is named by its thumbprint, covering the host and the Signature-Agent member, or, when $whole,
     * all that UCP asks besides.
     *
     * @param array<string, string> $headers the request's own
     *
     * @return array<string, string>
     */
    public function webBotAuth(string $method, string $authority, string $target, array $headers, string $body, int $created, int $expires, bool $whole = false): array
    {
        [$path, $query] = explode('?', $target, 2) + [1 => ''];
        $lower = array_change_key_case($headers);
        $added = ['Signature-Agent' => 'sig1="https://agent.example/.well-known/http-message-signatures-directory"'];
        if ($whole && $body !== '') {
            $added['Content-Digest'] = 'sha-256=:' . base64_encode(hash('sha256', $body, true)) . ':';
        }
        $lower += array_change_key_case($added);
        $values = ['"@authority"' => strtolower($authority), '"signature-agent";key="sig1"' => '"https://agent.example/.well-known/http-message-signatures-directory"'];
        if ($whole) {
            $values = ['"@method"' => $method] + $values + ['"@path"' => $path] + ($query === '' ? [] : ['"@query"' => '?' . $query]);
            foreach (array_intersect(['content-digest', 'content-type', 'ucp-agent', 'idempotency-key'], array_keys($lower)) as $field) {
                $values['"' . $field . '"'] = $lower[$field];
            }
        }
        $jwk = $this->jwk();
        $members = array_intersect_key($jwk, ['crv' => 0, 'kty' => 0, 'x' => 0, 'y' => 0]);
        ksort($members);
        $stated = '(' . implode(' ', array_keys($values)) . ');created=' . $created . ';expires=' . $expires . ';keyid="' . self::url(hash('sha256', (string) json_encode($members), true)) . '";tag="web-bot-auth"';
        $lines = [];
        foreach ($values as $component => $value) {
            $lines[] = $component . ': ' . $value;
        }
        $lines[] = '"@signature-params": ' . $stated;

        return $added + ['Signature-Input' => 'sig1=' . $stated, 'Signature' => 'sig1=:' . base64_encode($this->signature(implode("\n", $lines))) . ':'];
    }

    private function signature(string $base): string
    {
        if ($this->ed !== null) {
            return sodium_crypto_sign_detached($base, sodium_crypto_sign_secretkey($this->ed));
        }
        \assert($this->ec !== null);
        [, $hash, $bytes] = $this->ecdsa;
        openssl_sign($base, $der, $this->ec, $hash);
        \assert(\is_string($der));
        // DER's two numbers, side by side at the curve's width.
        $at = (\ord($der[1]) & 0x80) !== 0 ? 3 : 2;
        $r = substr($der, $at + 2, \ord($der[$at + 1]));
        $at += 2 + \strlen($r);
        $s = substr($der, $at + 2, \ord($der[$at + 1]));

        return str_pad(ltrim($r, "\0"), $bytes, "\0", \STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), $bytes, "\0", \STR_PAD_LEFT);
    }

    private static function url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
