<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use PHPUnit\Framework\Assert;

/** RSA keys made for one test: none is kept in the repository. */
final class RsaTestKeys
{
    /** @return array{string, string, string} a private key, its public key and a certificate of it, in PEM */
    public static function made(): array
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        Assert::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        $private = '';
        openssl_pkey_export($key, $private);
        $request = openssl_csr_new(['commonName' => 'pay.example'], $key);
        Assert::assertInstanceOf(\OpenSSLCertificateSigningRequest::class, $request);
        Assert::assertIsString($private);
        $signed = openssl_csr_sign($request, null, $private, 1);
        Assert::assertNotFalse($signed);
        openssl_x509_export($signed, $certificate);
        $read = openssl_pkey_get_private($private);
        Assert::assertNotFalse($read);
        $details = openssl_pkey_get_details($read);
        Assert::assertIsArray($details);
        Assert::assertIsString($certificate);
        Assert::assertIsString($details['key']);

        return [$private, $details['key'], $certificate];
    }
}
