<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * The RSA keys a script signs and checks with, read from PEM text. OpenSSL takes more than a key where it takes one:
 * a `file://` address is a file of the server's it opens. So it is never given the script's text: the text must be one
 * PEM block of a known kind, and what is handed on is that block written anew. A setting's field drops the line
 * breaks of what is pasted in it; the block is read without them. No message says anything of the key.
 */
final class RsaKeys
{
    /** The bits a key has: providers still give out test keys of 1024; past 4096 one signature takes the run's time. */
    private const int LEAST_BITS = 1024;
    private const int MOST_BITS = 4096;
    private const int MOST_BYTES = 16384;

    public static function private(#[\SensitiveParameter] string $pem): \OpenSSLAsymmetricKey
    {
        $key = \function_exists('openssl_pkey_get_private') ? openssl_pkey_get_private(self::block($pem, ['PRIVATE KEY', 'RSA PRIVATE KEY'], 'a private key')) : self::noOpenssl();

        return self::rsa($key, 'a private key');
    }

    public static function public(string $pem): \OpenSSLAsymmetricKey
    {
        $key = \function_exists('openssl_pkey_get_public') ? openssl_pkey_get_public(self::block($pem, ['PUBLIC KEY', 'CERTIFICATE'], 'a public key or a certificate')) : self::noOpenssl();

        return self::rsa($key, 'a public key or a certificate');
    }

    private static function noOpenssl(): never
    {
        throw new ScriptError('This server\'s PHP has no openssl: it can neither sign nor check a signature by a key');
    }

    /** @param list<string> $kinds */
    private static function block(#[\SensitiveParameter] string $pem, array $kinds, string $wanted): string
    {
        if (\strlen($pem) > self::MOST_BYTES || preg_match('/\A\s*-----BEGIN ([A-Z ]{3,40})-----([A-Za-z0-9+\/=\s]+)-----END \1-----\s*\z/', $pem, $found) !== 1 || !\in_array($found[1], $kinds, true)) {
            throw new ScriptError(\sprintf('The key is not %s in PEM: one block from "-----BEGIN %s-----" to its end, without a password', $wanted, $kinds[0]));
        }

        return "-----BEGIN {$found[1]}-----\n" . chunk_split((string) preg_replace('/\s+/', '', $found[2]), 64, "\n") . "-----END {$found[1]}-----\n";
    }

    private static function rsa(\OpenSSLAsymmetricKey|false $key, string $wanted): \OpenSSLAsymmetricKey
    {
        $details = $key === false ? false : openssl_pkey_get_details($key);
        // What OpenSSL says of a key it refused stays in its queue, for whoever asks next.
        while (openssl_error_string() !== false) {
            continue;
        }
        if ($key === false || $details === false) {
            throw new ScriptError(\sprintf('The key is not %s that can be read', $wanted));
        }
        if ($details['type'] !== \OPENSSL_KEYTYPE_RSA || $details['bits'] < self::LEAST_BITS || $details['bits'] > self::MOST_BITS) {
            throw new ScriptError(\sprintf('The key is an RSA key of %d to %d bits, not another', self::LEAST_BITS, self::MOST_BITS));
        }

        return $key;
    }
}
