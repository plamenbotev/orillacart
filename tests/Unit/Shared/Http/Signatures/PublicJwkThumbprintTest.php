<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http\Signatures;

use OrillaCart\Shared\Http\Signatures\PublicJwk;
use PHPUnit\Framework\TestCase;

/** PLAN 1015: a key is named by its thumbprint as RFC 7638 makes it, whatever else the JWK carries. */
final class PublicJwkThumbprintTest extends TestCase
{
    public function testAnEd25519KeysThumbprintIsTheOneRfc8037Gives(): void
    {
        // RFC 8037, appendix A.3.
        $jwk = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo'];

        self::assertSame('kPrK_qmxVWaYVA9wwBF6Iuo3vVzz7TxHCTwXBygrS4k', PublicJwk::thumbprint($jwk));
        self::assertSame('kPrK_qmxVWaYVA9wwBF6Iuo3vVzz7TxHCTwXBygrS4k', PublicJwk::thumbprint(['use' => 'sig', 'kid' => 'any'] + $jwk), 'only the key itself is hashed');
    }

    public function testAKeyNotCheckedHereHasNone(): void
    {
        self::assertNull(PublicJwk::thumbprint(['kty' => 'RSA', 'n' => 'AQAB', 'e' => 'AQAB']));
        self::assertNull(PublicJwk::thumbprint(['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo', 'use' => 'enc']));
        self::assertNull(PublicJwk::thumbprint(['kty' => 'EC', 'crv' => 'P-256', 'x' => 'not","a":"key']));
    }
}
