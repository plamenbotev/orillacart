<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http\Signatures;

use Nyholm\Psr7\ServerRequest;
use OrillaCart\Shared\Http\Signatures\MessageSignatures;
use OrillaCart\Shared\Http\Signatures\PublicJwk;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use OrillaCart\Tests\Fixtures\Agents\SigningAgent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** HTTP message signatures as RFC 9421 writes them, with its own example and keys made here. */
final class MessageSignaturesTest extends TestCase
{
    /** RFC 9421, appendix B.2.6: the test request signed with the test Ed25519 key. */
    private const string INPUT = 'sig-b26=("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"';
    private const string SIGNATURE = 'sig-b26=:wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==:';
    private const array KEY = ['kty' => 'OKP', 'crv' => 'Ed25519', 'kid' => 'test-key-ed25519', 'x' => 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'];

    public function testTheRfcsOwnExampleVerifies(): void
    {
        $message = self::rfcRequest();
        $claimed = MessageSignatures::claimed(self::INPUT, self::SIGNATURE);
        self::assertCount(1, $claimed);
        self::assertSame(['sig-b26', 'test-key-ed25519', 1618884473, null], [$claimed[0]->label, $claimed[0]->keyId(), $claimed[0]->created(), $claimed[0]->expires()]);
        self::assertTrue($claimed[0]->covers('@authority'));

        $base = MessageSignatures::base($claimed[0], $message);

        self::assertIsString($base);
        self::assertStringEndsWith('"@signature-params": ("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"', $base);
        self::assertTrue(PublicJwk::verifies(self::KEY, $base, $claimed[0]->signature));
        self::assertTrue(MessageSignatures::bodyIsDigested($message), 'its sha-512 digest is the body\'s');
        self::assertFalse(MessageSignatures::bodyIsDigested($message, ['sha-256']), 'none in the one algorithm asked for');
    }

    /** PLAN 1093: the address a signature is for is the receiver's own, not the Host the sender wrote. */
    public function testTheSignedAuthorityIsTheReceiversOwnAddress(): void
    {
        $request = new ServerRequest('POST', 'https://other-shop.example/wp-json/x?a=1', ['Host' => 'other-shop.example'], '{}', '1.1', ['REQUEST_URI' => '/wp-json/x?a=1']);

        $message = SignedMessage::fromRequest($request, SignedMessage::authorityOf('https://Shop.Example:8443/wp-json/orillacart/v1/ucp'));

        self::assertSame(['shop.example:8443', '/wp-json/x', 'a=1'], [$message->authority, $message->path, $message->query]);
        self::assertSame('shop.example', SignedMessage::authorityOf('https://shop.example/wp-json/'));
    }

    public function testAChangedRequestNoLongerVerifies(): void
    {
        $claimed = MessageSignatures::claimed(self::INPUT, self::SIGNATURE)[0];
        $changed = new SignedMessage('POST', 'example.com', '/bar', 'param=Value&Pet=dog', self::rfcRequest()->headers, '{"hello": "world"}');

        $base = MessageSignatures::base($claimed, $changed);

        self::assertIsString($base);
        self::assertFalse(PublicJwk::verifies(self::KEY, $base, $claimed->signature));
        self::assertFalse(MessageSignatures::bodyIsDigested(new SignedMessage('POST', 'example.com', '/foo', '', self::rfcRequest()->headers, '{"hello": "mallory"}')));
        self::assertNull(MessageSignatures::bodyIsDigested(new SignedMessage('GET', 'example.com', '/foo', '', [], '')), 'no digest given');
    }

    public function testWhatASignatureCoversThatTheRequestLacksMakesNoBase(): void
    {
        $claimed = MessageSignatures::claimed('sig1=("@method" "idempotency-key");keyid="k"', 'sig1=:AAAA:')[0];

        self::assertNull(MessageSignatures::base($claimed, new SignedMessage('POST', 'shop.example', '/', '', [], '')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadable(): iterable
    {
        yield 'no bytes for the label' => ['sig1=("@method");keyid="k"', 'sig2=:AAAA:'];
        yield 'bytes that are not base64' => ['sig1=("@method");keyid="k"', 'sig1=:not base64:'];
        yield 'a derived component not known here' => ['sig1=("@method" "@status");keyid="k"', 'sig1=:AAAA:'];
        yield 'a component with a parameter' => ['sig1=("@method" "content-type";sf);keyid="k"', 'sig1=:AAAA:'];
        yield 'a member of a field other than Signature-Agent' => ['sig1=("@method" "content-type";key="a");keyid="k"', 'sig1=:AAAA:'];
        yield 'a parameter not known here' => ['sig1=("@method");keyid="k";shoe=1', 'sig1=:AAAA:'];
        yield 'a parameter given twice' => ['sig1=("@method");keyid="k";keyid="l"', 'sig1=:AAAA:'];
        yield 'a component named twice' => ['sig1=("@method" "@method");keyid="k"', 'sig1=:AAAA:'];
        yield 'nothing covered' => ['sig1=();keyid="k"', 'sig1=:AAAA:'];
        yield 'not a list' => ['sig1="@method"', 'sig1=:AAAA:'];
        yield 'a field too long to read' => ['sig1=("@method");keyid="' . str_repeat('k', 9000) . '"', 'sig1=:AAAA:'];
    }

    #[DataProvider('unreadable')]
    public function testWhatIsNotUnderstoodIsNotHalfRead(string $input, string $signature): void
    {
        self::assertSame([], MessageSignatures::claimed($input, $signature));
    }

    /** PLAN 1015: Web Bot Auth covers one member of Signature-Agent, the one that names the signer. */
    public function testAMemberOfSignatureAgentIsCoveredAsItWasWritten(): void
    {
        $claimed = MessageSignatures::claimed('sig1=("@authority" "signature-agent";key="sig1");keyid="k"', 'sig1=:AAAA:');
        self::assertCount(1, $claimed);
        self::assertSame(['@authority', 'signature-agent;key="sig1"'], $claimed[0]->components);
        self::assertSame('("@authority" "signature-agent";key="sig1");keyid="k"', $claimed[0]->stated);

        $message = static fn(string $agent): SignedMessage => new SignedMessage('GET', 'Shop.example', '/', '', ['Signature-Agent' => $agent], '');
        self::assertSame(
            "\"@authority\": shop.example\n\"signature-agent\";key=\"sig1\": \"https://agent.example/keys\"\n\"@signature-params\": " . $claimed[0]->stated,
            MessageSignatures::base($claimed[0], $message('other="https://else.example", sig1="https://agent.example/keys"')),
        );
        self::assertNull(MessageSignatures::base($claimed[0], $message('other="https://else.example"')), 'no such member');
        self::assertNull(MessageSignatures::base($claimed[0], $message('sig1=?1')), 'not a string');
        self::assertNull(MessageSignatures::base($claimed[0], $message('sig1="https://agent.example/keys";a=1')), 'a string with parameters is not signed as it was written');
        self::assertNull(MessageSignatures::base($claimed[0], new SignedMessage('GET', 'shop.example', '/', '', [], '')), 'no such field');
    }

    public function testSeveralSignaturesAreReadEachWithItsOwn(): void
    {
        $claimed = MessageSignatures::claimed('a=("@method");keyid="one, two", b=("@path" "ucp-agent");keyid="b";expires=20', 'b=:Yg==:, a=:YQ==:');

        self::assertSame([['a', 'one, two', 'a'], ['b', 'b', 'b']], array_map(static fn($one): array => [$one->label, $one->keyId(), $one->signature], $claimed));
        self::assertSame(20, $claimed[1]->expires());
    }

    /** @return iterable<string, array{'P-256'|'P-384'|'Ed25519'}> */
    public static function curves(): iterable
    {
        yield 'ES256' => ['P-256'];
        yield 'ES384' => ['P-384'];
        yield 'Ed25519' => ['Ed25519'];
    }

    /**
     * @param 'P-256'|'P-384'|'Ed25519' $curve
     */
    #[DataProvider('curves')]
    public function testAKeysSignatureVerifiesWithItsPublicKeyAndNoOther(string $curve): void
    {
        $agent = new SigningAgent('k', $curve);
        $other = new SigningAgent('k', $curve);
        // Many times: an ECDSA number now and then starts with zeros, or with a high bit, which DER writes otherwise.
        for ($n = 0; $n < 40; ++$n) {
            $body = '{"n":' . $n . '}';
            $headers = ['Content-Type' => 'application/json', 'Idempotency-Key' => 'key-' . $n];
            $signed = $agent->sign('POST', 'Shop.Example', '/wp-json/x?a=1', $headers, $body);
            $message = new SignedMessage('POST', 'shop.example', '/wp-json/x', 'a=1', $headers + $signed, $body);
            $claimed = MessageSignatures::claimed($signed['Signature-Input'], $signed['Signature'])[0];
            self::assertSame(['@method', '@authority', '@path', '@query', 'content-digest', 'content-type', 'idempotency-key'], $claimed->components);
            $base = MessageSignatures::base($claimed, $message);
            self::assertIsString($base);

            self::assertTrue(PublicJwk::verifies($agent->jwk(), $base, $claimed->signature));
            self::assertFalse(PublicJwk::verifies($other->jwk(), $base, $claimed->signature));
            self::assertFalse(PublicJwk::verifies($agent->jwk(), $base . ' ', $claimed->signature));
        }
        self::assertTrue(PublicJwk::isChecked($agent->jwk()));
    }

    public function testOnlyPublicSigningKeysOfKnownKindsAreChecked(): void
    {
        $jwk = new SigningAgent()->jwk();

        self::assertTrue(PublicJwk::isChecked(['alg' => 'ES256'] + $jwk));
        self::assertFalse(PublicJwk::isChecked(['alg' => 'ES384'] + $jwk), 'an algorithm that is not its curve\'s');
        self::assertFalse(PublicJwk::isChecked(['use' => 'enc'] + $jwk));
        self::assertFalse(PublicJwk::isChecked(['key_ops' => ['sign']] + $jwk));
        self::assertTrue(PublicJwk::isChecked(['key_ops' => ['verify']] + $jwk));
        self::assertFalse(PublicJwk::isChecked(['kty' => 'RSA', 'n' => 'AQAB', 'e' => 'AQAB']));
        self::assertFalse(PublicJwk::isChecked(['crv' => 'secp256k1'] + $jwk));
        self::assertFalse(PublicJwk::verifies(['kty' => 'RSA', 'n' => 'AQAB', 'e' => 'AQAB'], 'x', str_repeat('s', 64)));
        self::assertFalse(PublicJwk::verifies(['d' => 'AQAB'] + $jwk, 'x', str_repeat('s', 64)), 'a private key verifies nothing');
        self::assertFalse(PublicJwk::verifies(['x' => str_repeat('A', 43), 'y' => str_repeat('A', 43)] + $jwk, 'x', str_repeat('s', 64)), 'not a point of the curve');
        self::assertFalse(PublicJwk::verifies($jwk, 'x', 'short'));
    }

    private static function rfcRequest(): SignedMessage
    {
        return new SignedMessage('POST', 'example.com', '/foo', 'param=Value&Pet=dog', [
            'Host' => 'example.com',
            'Date' => 'Tue, 20 Apr 2021 02:07:55 GMT',
            'Content-Type' => 'application/json',
            'Content-Digest' => 'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:',
            'Content-Length' => '18',
        ], '{"hello": "world"}');
    }
}
