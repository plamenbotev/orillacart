<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\RsaTestKeys;
use PHPUnit\Framework\TestCase;

/** What a scripted gateway checks a provider's signature with. */
final class CryptoFunctionsTest extends TestCase
{
    public function testAnHmacIsThatOfTheDataWithTheKeyAsHexOrBase64(): void
    {
        self::assertSame(hash_hmac('sha256', 't=1.{"a":1}', 'whsec'), self::call('crypto.hmac', ['sha256', 't=1.{"a":1}', 'whsec']));
        self::assertSame(base64_encode(hash_hmac('sha512', 'body', 'key', true)), self::call('crypto.hmac', ['SHA512', 'body', 'key', 'base64']));
    }

    public function testOnlyStrongHashesAndAKeyAreTaken(): void
    {
        foreach ([['md5', 'body', 'key'], ['sha1', 'body', 'key'], ['sha256', 'body', ''], ['sha256', 'body', 'key', 'binary']] as $arguments) {
            try {
                self::call('crypto.hmac', $arguments);
                self::fail(implode(', ', $arguments));
            } catch (ScriptError) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testEqualsComparesWholeStrings(): void
    {
        self::assertTrue(self::call('crypto.equals', ['abc', 'abc']));
        self::assertFalse(self::call('crypto.equals', ['abc', 'abd']));
        self::assertFalse(self::call('crypto.equals', ['abc', 'ab']));
    }

    public function testASignatureByAKeyIsCheckedWithItsPublicKeyOrCertificate(): void
    {
        [$private, $public, $certificate] = self::keys();
        $signature = self::call('crypto.sign', ['rsa-sha256', 'a-b-c', $private]);

        self::assertIsString($signature);
        self::assertSame(1, openssl_verify('a-b-c', (string) base64_decode($signature, true), $public, \OPENSSL_ALGO_SHA256), 'as any other reads it');
        foreach ([$public, $certificate, str_replace("\n", ' ', $public), str_replace("\n", '', $certificate)] as $key) {
            self::assertTrue(self::call('crypto.verify', ['rsa-sha256', 'a-b-c', $signature, $key]), 'with or without its line breaks');
        }
        self::assertTrue(self::call('crypto.verify', ['RSA-SHA512', 'a', self::call('crypto.sign', ['rsa-sha512', 'a', str_replace("\n", '', $private), 'hex']), $public, 'hex']));
        foreach ([['a-b-d', $signature], ['a-b-c', ''], ['a-b-c', 'not base64!'], ['a-b-c', base64_encode('x')]] as [$data, $given]) {
            self::assertFalse(self::call('crypto.verify', ['rsa-sha256', $data, $given, $public]));
        }
        self::assertFalse(self::call('crypto.verify', ['rsa-sha384', 'a-b-c', $signature, $public]), 'another hash');
        self::assertFalse(self::call('crypto.verify', ['rsa-sha256', 'a-b-c', $signature, self::keys()[1]]), 'another key');
    }

    public function testNothingButARsaKeyInPemIsReadAsOne(): void
    {
        [$private, $public] = self::keys();
        $file = (string) tempnam(sys_get_temp_dir(), 'key');
        file_put_contents($file, $private);
        $curve = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertNotFalse($curve);
        openssl_pkey_export($curve, $elliptic);
        openssl_pkey_export($private, $locked, 'password');
        self::assertIsString($locked);
        try {
            foreach (['a file' => 'file://' . $file, 'a path' => $file, 'nothing' => '', 'a public key' => $public, 'another kind' => $elliptic, 'with a password' => $locked, 'two' => $private . $private, 'text around' => 'x' . $private, 'broken' => "-----BEGIN PRIVATE KEY-----\nAAAA\n-----END PRIVATE KEY-----"] as $what => $key) {
                try {
                    self::call('crypto.sign', ['rsa-sha256', 'a', $key]);
                    self::fail($what);
                } catch (ScriptError $e) {
                    self::assertStringStartsWith('The key is', $e->getMessage(), $what);
                    self::assertStringNotContainsString('AAAA', $e->getMessage());
                }
            }
            foreach ([['crypto.verify', ['rsa-sha256', 'a', 'eA==', $private]], ['crypto.sign', ['rsa-sha1', 'a', $private]], ['crypto.sign', ['rsa-sha256', 'a', $private, 'binary']]] as [$function, $arguments]) {
                try {
                    self::call($function, $arguments);
                    self::fail($function);
                } catch (ScriptError) {
                    self::addToAssertionCount(1);
                }
            }
        } finally {
            unlink($file);
        }
    }

    /** @return array{string, string, string} a private key, its public key and a certificate of it */
    private static function keys(): array
    {
        return RsaTestKeys::made();
    }

    /** @param list<mixed> $arguments */
    private static function call(string $function, array $arguments): mixed
    {
        return new Context(HostCatalog::of(new CryptoFunctions()->functions()), new Budget(), new Grant('pay', [], []))->call($function, $arguments);
    }
}
