<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `crypto`: what a script needs to tell a provider's signed message from a made-up one: the HMAC a provider signs
 * with, and a comparison that takes as long whatever the strings hold, so timing it tells nothing of the secret;
 * the digest some providers sign a payment's fields with; and random values for a nonce or an idempotency key.
 */
final readonly class CryptoFunctions implements HostNamespace
{
    /** The hashes providers sign webhooks with; nothing weaker. */
    private const array ALGORITHMS = ['sha256', 'sha384', 'sha512'];

    /**
     * The digests `crypto.hash` writes: those of HMAC, and the older ones some providers still sign a payment's
     * fields with (an MD5 of them); never for keeping a secret.
     */
    private const array DIGESTS = ['sha256', 'sha384', 'sha512', 'sha1', 'md5'];

    /** How a signature comes written. */
    private const array ENCODINGS = ['hex', 'base64'];

    public function functions(): array
    {
        // Each only works a value out: none changes the shop or reaches outside it.
        return HostFunction::reading([
            new HostFunction('crypto.hmac', static function (Context $c, mixed $algorithm, mixed $data, mixed $key, mixed $encoding = 'hex'): string {
                $algorithm = strtolower(Ops::text($algorithm));
                $encoding = strtolower(Ops::text($encoding));
                if (!\in_array($algorithm, self::ALGORITHMS, true)) {
                    throw new ScriptError(\sprintf('crypto.hmac takes %s, not "%s"', implode(', ', self::ALGORITHMS), $algorithm));
                }
                if (!\in_array($encoding, self::ENCODINGS, true)) {
                    throw new ScriptError(\sprintf('crypto.hmac writes hex or base64, not "%s"', $encoding));
                }
                $key = Ops::text($key);
                if ($key === '') {
                    throw new ScriptError('crypto.hmac needs a key: a signature with none proves nothing');
                }
                $mac = hash_hmac($algorithm, Ops::text($data), $key, true);

                return $encoding === 'hex' ? bin2hex($mac) : base64_encode($mac);
            }, 3, 4, 'crypto.hmac("sha256", data, key, "hex"?): the HMAC of the data with the key (sha256, sha384 or sha512), written as hex or base64'),
            new HostFunction('crypto.hash', static function (Context $c, mixed $algorithm, mixed $data, mixed $encoding = 'hex'): string {
                $algorithm = strtolower(Ops::text($algorithm));
                $encoding = strtolower(Ops::text($encoding));
                if (!\in_array($algorithm, self::DIGESTS, true)) {
                    throw new ScriptError(\sprintf('crypto.hash takes %s, not "%s"', implode(', ', self::DIGESTS), $algorithm));
                }
                if (!\in_array($encoding, self::ENCODINGS, true)) {
                    throw new ScriptError(\sprintf('crypto.hash writes hex or base64, not "%s"', $encoding));
                }
                $digest = hash($algorithm, Ops::text($data), true);

                return $encoding === 'hex' ? bin2hex($digest) : base64_encode($digest);
            }, 2, 3, 'crypto.hash("sha256", data, "hex"?): the digest of the data (sha256, sha384, sha512, or sha1 and md5 where a provider signs with them), written as hex or base64'),
            new HostFunction('crypto.random', static function (Context $c, mixed $bytes = 16, mixed $encoding = 'hex'): string {
                $count = \is_int($bytes) ? $bytes : (ctype_digit(Ops::text($bytes)) ? (int) Ops::text($bytes) : 0);
                $encoding = strtolower(Ops::text($encoding));
                if ($count < 1 || $count > 256) {
                    throw new ScriptError('crypto.random makes 1 to 256 bytes');
                }
                if (!\in_array($encoding, self::ENCODINGS, true)) {
                    throw new ScriptError(\sprintf('crypto.random writes hex or base64, not "%s"', $encoding));
                }
                $random = random_bytes($count);

                return $encoding === 'hex' ? bin2hex($random) : base64_encode($random);
            }, 0, 2, 'crypto.random(bytes?, "hex"?): that many random bytes (16 when not said, at most 256), written as hex or base64: a nonce, a state to check on return'),
            new HostFunction('crypto.uuid', static fn(Context $c): string => self::uuid(), 0, 0, 'crypto.uuid(): a new random UUID (version 4), as a provider\'s idempotency key takes one'),
            new HostFunction('crypto.equals', static fn(Context $c, mixed $known, mixed $given): bool => hash_equals(Ops::text($known), Ops::text($given)), 2, 2, 'crypto.equals(expected, given): whether two strings are the same, in a time that tells nothing of where they differ: compare signatures with it, never with =='),
        ]);
    }

    /** A version 4 UUID (RFC 9562): random digits but for the version, 4, and the variant, 8 to b. */
    private static function uuid(): string
    {
        $digits = bin2hex(random_bytes(16));
        $digits[12] = '4';
        $digits[16] = '89ab'[random_int(0, 3)];

        return implode('-', [substr($digits, 0, 8), substr($digits, 8, 4), substr($digits, 12, 4), substr($digits, 16, 4), substr($digits, 20)]);
    }
}
