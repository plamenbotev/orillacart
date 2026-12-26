<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Signatures;

/**
 * Checks a signature with a public key given as a JWK (RFC 7517), for the three kinds HTTP message signatures
 * are made with here: ECDSA on P-256 with SHA-256, on P-384 with SHA-384 (the signature r and s side by side,
 * as RFC 9421 writes it), and Ed25519. The key's kind decides how it is checked, never what the message says of
 * itself; any other key verifies nothing.
 */
final class PublicJwk
{
    /** The curve's key as a certificate would carry it (SubjectPublicKeyInfo), up to the point itself. */
    private const array CURVES = [
        'P-256' => ['bytes' => 32, 'hash' => \OPENSSL_ALGO_SHA256, 'prefix' => '3059301306072a8648ce3d020106082a8648ce3d030107034200'],
        'P-384' => ['bytes' => 48, 'hash' => \OPENSSL_ALGO_SHA384, 'prefix' => '3076301006072a8648ce3d020106052b81040022036200'],
    ];

    /**
     * @param array<mixed> $jwk
     */
    public static function verifies(array $jwk, string $signed, #[\SensitiveParameter] string $signature): bool
    {
        $kind = $jwk['kty'] ?? null;
        $curve = $jwk['crv'] ?? null;
        $x = self::bytes($jwk['x'] ?? null);
        if ($x === null || isset($jwk['d'])) {
            // No key, or a private one: nobody publishes that, and nothing is checked with it.
            return false;
        }
        if ($kind === 'OKP' && $curve === 'Ed25519') {
            return \strlen($x) === \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && \strlen($signature) === \SODIUM_CRYPTO_SIGN_BYTES
                && sodium_crypto_sign_verify_detached($signature, $signed, $x);
        }
        $y = self::bytes($jwk['y'] ?? null);
        if ($kind !== 'EC' || !\is_string($curve) || !isset(self::CURVES[$curve]) || $y === null || !\function_exists('openssl_verify')) {
            return false;
        }
        ['bytes' => $bytes, 'hash' => $hash, 'prefix' => $prefix] = self::CURVES[$curve];
        if (\strlen($x) !== $bytes || \strlen($y) !== $bytes || \strlen($signature) !== 2 * $bytes) {
            return false;
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode((string) hex2bin($prefix) . "\x04" . $x . $y), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            // Not a point of the curve.
            while (openssl_error_string() !== false);

            return false;
        }
        $sequence = self::integer(substr($signature, 0, $bytes)) . self::integer(substr($signature, $bytes));
        $verified = openssl_verify($signed, "\x30" . self::length(\strlen($sequence)) . $sequence, $key, $hash) === 1;
        while (openssl_error_string() !== false);

        return $verified;
    }

    /**
     * Whether the key is of a kind checked here, and for signing: not one for encryption (`use: enc`), nor one
     * whose `key_ops` leave verifying out, nor one that names an algorithm other than its curve's.
     *
     * @param array<mixed> $jwk
     */
    public static function isChecked(array $jwk): bool
    {
        $algorithm = match (true) {
            ($jwk['kty'] ?? null) === 'OKP' && ($jwk['crv'] ?? null) === 'Ed25519' => 'EdDSA',
            ($jwk['kty'] ?? null) === 'EC' && ($jwk['crv'] ?? null) === 'P-256' => 'ES256',
            ($jwk['kty'] ?? null) === 'EC' && ($jwk['crv'] ?? null) === 'P-384' => 'ES384',
            default => null,
        };

        return $algorithm !== null
            && (!isset($jwk['alg']) || $jwk['alg'] === $algorithm)
            && (!isset($jwk['use']) || $jwk['use'] === 'sig')
            && (!isset($jwk['key_ops']) || (\is_array($jwk['key_ops']) && \in_array('verify', $jwk['key_ops'], true)));
    }

    /**
     * The key's thumbprint (RFC 7638, SHA-256, base64url), which some signers name a key by; null for a key of a
     * kind not checked here.
     *
     * @param array<mixed> $jwk
     */
    public static function thumbprint(array $jwk): ?string
    {
        $members = match (true) {
            ($jwk['kty'] ?? null) === 'OKP' => ['crv', 'kty', 'x'],
            ($jwk['kty'] ?? null) === 'EC' => ['crv', 'kty', 'x', 'y'],
            default => null,
        };
        if ($members === null || !self::isChecked($jwk)) {
            return null;
        }
        $pairs = [];
        foreach ($members as $member) {
            $value = $jwk[$member] ?? null;
            if (!\is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,200}$/D', $value) !== 1) {
                return null;
            }
            $pairs[] = '"' . $member . '":"' . $value . '"';
        }

        return rtrim(strtr(base64_encode(hash('sha256', '{' . implode(',', $pairs) . '}', true)), '+/', '-_'), '=');
    }

    /** A JWK member's bytes (base64url, unpadded), or null. */
    private static function bytes(mixed $member): ?string
    {
        if (!\is_string($member) || preg_match('/^[A-Za-z0-9_-]{1,200}$/D', $member) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($member, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    /** A number as DER writes it: no leading zeros, and never read as negative. */
    private static function integer(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || \ord($bytes[0]) >= 0x80) {
            $bytes = "\x00" . $bytes;
        }

        return "\x02" . self::length(\strlen($bytes)) . $bytes;
    }

    private static function length(int $length): string
    {
        return $length < 0x80 ? pack('C', $length) : "\x81" . pack('C', $length);
    }
}
