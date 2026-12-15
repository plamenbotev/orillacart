<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\ShopSigningKeys;
use OrillaCart\Agents\Application\SigningKeyStore;
use OrillaCart\Shared\Http\Signatures\MessageSignatures;
use OrillaCart\Shared\Http\Signatures\PublicJwk;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 672: the shop's signing key.
 *
 * @phpstan-import-type KeptKey from SigningKeyStore
 */
final class ShopSigningKeysTest extends TestCase
{
    /** @var list<KeptKey> */
    private array $kept = [];
    private bool $anotherRequestWasFirst = false;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-15 10:00:00');
    }

    public function testTheShopGetsItsKeyWhenTheProfileIsFirstAskedFor(): void
    {
        $published = $this->keys()->published();

        self::assertCount(1, $published);
        self::assertSame(['kid', 'kty', 'crv', 'x', 'y', 'use', 'alg'], array_keys($published[0]));
        self::assertSame(['EC', 'P-256', 'sig', 'ES256'], [$published[0]['kty'], $published[0]['crv'], $published[0]['use'], $published[0]['alg']]);
        self::assertStringStartsWith('shop-2026-12-15-', $published[0]['kid']);
        self::assertTrue(PublicJwk::isChecked($published[0]));
        self::assertSame($published, $this->keys()->published(), 'and keeps it');

        // The private half kept is the public half's: what it signs checks with the key published.
        $private = openssl_pkey_get_private($this->kept[0]['private']);
        self::assertNotFalse($private);
        openssl_sign('an order update', $der, $private, 'sha256');
        self::assertIsString($der);
        self::assertTrue(PublicJwk::verifies($published[0], 'an order update', self::sideBySide($der)));
    }

    public function testWhatTheShopSendsIsSignedAsItsProfilesKeyChecks(): void
    {
        $keys = $this->keys();
        $body = '{"id":"1042"}';
        $headers = ['Content-Type' => 'application/json', 'UCP-Agent' => 'profile="https://shop.example/.well-known/ucp"', 'Webhook-Id' => 'e1'];

        $signed = $keys->signed('post', 'https://Platform.Example:8443/hooks/orders?shop=7', $headers, $body);

        self::assertIsArray($signed, 'a shop without a key makes one to sign with');
        self::assertSame(['Content-Digest', 'Signature-Input', 'Signature'], array_keys($signed));
        $message = new SignedMessage('POST', 'platform.example:8443', '/hooks/orders', 'shop=7', $headers + $signed, $body);
        self::assertTrue(MessageSignatures::bodyIsDigested($message, ['sha-256']));
        $claimed = MessageSignatures::claimed($signed['Signature-Input'], $signed['Signature']);
        self::assertCount(1, $claimed);
        self::assertSame(['@method', '@authority', '@path', '@query', 'content-digest', 'content-type', 'ucp-agent'], $claimed[0]->components);
        self::assertSame([$keys->published()[0]['kid'], $this->clock->now()->getTimestamp()], [$claimed[0]->keyId(), (int) ($claimed[0]->parameters['created'] ?? 0)]);
        self::assertArrayNotHasKey('alg', $claimed[0]->parameters, 'UCP reads the algorithm from the key');
        $base = MessageSignatures::base($claimed[0], $message);
        self::assertIsString($base);
        self::assertSame(64, \strlen($claimed[0]->signature), 'the two numbers side by side, not as OpenSSL writes them');
        self::assertTrue(PublicJwk::verifies($keys->published()[0], $base, $claimed[0]->signature));
        // Another body, another address: not what was signed.
        $other = new SignedMessage('POST', 'platform.example:8443', '/hooks/orders', 'shop=8', $headers + $signed, $body);
        self::assertFalse(PublicJwk::verifies($keys->published()[0], (string) MessageSignatures::base($claimed[0], $other), $claimed[0]->signature));

        // An address with nothing after its name is signed as "/", and the usual port is not named.
        $plain = $keys->signed('POST', 'https://platform.example', $headers, $body);
        self::assertIsArray($plain);
        $claimed = MessageSignatures::claimed($plain['Signature-Input'], $plain['Signature']);
        self::assertSame(['@method', '@authority', '@path', 'content-digest', 'content-type', 'ucp-agent'], $claimed[0]->components ?? null);
        $base = MessageSignatures::base($claimed[0], new SignedMessage('POST', 'platform.example', '/', '', $headers + $plain, $body));
        self::assertTrue(PublicJwk::verifies($keys->published()[0], (string) $base, $claimed[0]->signature));

        // After a rotation it signs with the new key.
        $second = $keys->rotate();
        $again = $keys->signed('POST', 'https://platform.example/', $headers, $body);
        self::assertIsArray($again);
        self::assertSame($second, MessageSignatures::claimed($again['Signature-Input'], $again['Signature'])[0]->keyId());
    }

    public function testRotatingPublishesTheKeyBeforeForAWeekMore(): void
    {
        $keys = $this->keys();
        $first = $keys->published()[0]['kid'];

        $this->clock->modify('+1 day');
        $second = $keys->rotate();

        self::assertIsString($second);
        self::assertNotSame($first, $second);
        self::assertSame([$second, $first], array_column($keys->published(), 'kid'), 'the one it signs with first');

        $this->clock->modify('+6 days 23 hours');
        self::assertSame([$second, $first], array_column($keys->published(), 'kid'));
        $this->clock->modify('+2 hours');
        self::assertSame([$second], array_column($keys->published(), 'kid'), 'a week after it was replaced');

        $third = $keys->rotate();
        self::assertSame([$third, $second], array_column($this->kept, 'kid'), 'and what left the profile is no longer kept');
    }

    public function testAKeyThatCanNoLongerBeOpenedIsReplaced(): void
    {
        $keys = $this->keys();
        $lost = $keys->published()[0]['kid'];
        // The site's salts changed: the sealed private key opens no more.
        $this->kept[0]['private'] = '';

        $published = array_column($keys->published(), 'kid');

        self::assertCount(2, $published);
        self::assertSame($lost, $published[1], 'still published a week, for what it signed');
        self::assertNotSame('', $this->kept[0]['private']);
    }

    public function testTwoFirstRequestsAtOnceAgreeOnOneKey(): void
    {
        $this->anotherRequestWasFirst = true;

        $published = $this->keys()->published();

        self::assertSame(['the-other-requests'], array_column($published, 'kid'));
    }

    private function keys(): ShopSigningKeys
    {
        $store = new class ($this->kept, $this->anotherRequestWasFirst) implements SigningKeyStore {
            /** @param list<array{kid: string, jwk: array<string, string>, private: string, created: int, retired: ?int}> $kept */
            public function __construct(private array &$kept, private bool &$anotherWasFirst) {}

            public function all(): array
            {
                return $this->kept;
            }

            public function begin(array $keys): bool
            {
                if ($this->anotherWasFirst) {
                    $this->kept = [['kid' => 'the-other-requests', 'jwk' => ['kid' => 'the-other-requests'], 'private' => 'pem', 'created' => 1, 'retired' => null]];

                    return false;
                }
                $this->kept = $keys;

                return true;
            }

            public function replace(array $keys): void
            {
                $this->kept = $keys;
            }
        };

        return new ShopSigningKeys($store, $this->clock, new NullLogger());
    }

    /** A DER signature's two numbers side by side, 32 bytes each, as HTTP message signatures carry them. */
    private static function sideBySide(string $der): string
    {
        $at = 2;
        $r = substr($der, $at + 2, \ord($der[$at + 1]));
        $at += 2 + \strlen($r);
        $s = substr($der, $at + 2, \ord($der[$at + 1]));

        return str_pad(ltrim($r, "\0"), 32, "\0", \STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", \STR_PAD_LEFT);
    }
}
