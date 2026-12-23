<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentSignatures;
use OrillaCart\Agents\Application\PlatformProfiles;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use OrillaCart\Tests\Fixtures\Agents\InMemoryUsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\SigningAgent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** PLAN 673: a request an agent signed is taken only when a signature of the whole of it holds. */
final class AgentSignaturesTest extends TestCase
{
    private const string PROFILE = 'https://agent.example/profile.json';
    private const array HEADERS = ['Content-Type' => 'application/json', 'UCP-Agent' => 'profile="' . self::PROFILE . '"', 'Idempotency-Key' => 'key-1'];
    private const string TARGET = '/wp-json/orillacart/v1/ucp/checkout-sessions';
    private const string BODY = '{"line_items":[]}';

    /** @var list<array<string, mixed>> the keys the profile has kept */
    private array $kept = [];
    /** @var list<array<string, mixed>> the keys the profile publishes now */
    private array $published = [];
    private int $readAnew = 0;
    private bool $required = false;
    private SigningAgent $agent;
    private InMemoryUsedSignatures $used;

    protected function setUp(): void
    {
        $this->agent = self::agent();
        $this->used = new InMemoryUsedSignatures(new MockClock('2026-12-15 10:00:00'));
        $this->kept = $this->published = [$this->agent->jwk()];
    }

    public function testASignedRequestIsTaken(): void
    {
        self::assertTrue($this->signatures()->check($this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY)), self::PROFILE), 'and proves whose it is');
    }

    public function testAnUnsignedRequestIsTakenUnlessTheOwnerAsksForSignatures(): void
    {
        self::assertFalse($this->signatures()->check($this->request([]), self::PROFILE), 'and proves nothing');

        $this->required = true;

        self::assertSame([401, 'signature_missing'], $this->refusal($this->request([])));
    }

    public function testABodyChangedOnTheWayIsRefused(): void
    {
        $signed = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);

        self::assertSame([400, 'digest_mismatch'], $this->refusal(new SignedMessage('POST', 'shop.example', self::TARGET, '', self::HEADERS + $signed, '{"line_items":[{"quantity":99}]}')));
        self::assertSame([400, 'digest_mismatch'], $this->refusal($this->request(['Content-Digest' => 'sha-512=:' . base64_encode(hash('sha512', self::BODY, true)) . ':'] + $signed)), 'the digest is SHA-256');
    }

    public function testARequestChangedOnTheWayIsRefused(): void
    {
        $signed = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);

        self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('POST', 'other-shop.example', self::TARGET, '', self::HEADERS + $signed, self::BODY)), 'sent to another shop');
        self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('POST', 'shop.example', self::TARGET . '/chk_1/cancel', '', self::HEADERS + $signed, self::BODY)), 'to another address');
        self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('POST', 'shop.example', self::TARGET, '', ['Idempotency-Key' => 'key-2'] + self::HEADERS + $signed, self::BODY)), 'with another key');
    }

    public function testASignatureThatCoversTooLittleDoesNotCount(): void
    {
        // All but the idempotency key, which another request could then be sent with.
        $signed = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, ['@method', '@authority', '@path', 'content-digest', 'content-type', 'ucp-agent']);

        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($signed)));

        // A query, when there is one.
        $query = $this->agent->sign('GET', 'shop.example', '/?rest_route=/orillacart/v1/ucp/checkout-sessions/chk_1', [], '', ['@method', '@authority', '@path']);
        self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('GET', 'shop.example', '/', 'rest_route=/orillacart/v1/ucp/checkout-sessions/chk_1', $query, '')));
        $whole = $this->agent->sign('GET', 'shop.example', '/?rest_route=/orillacart/v1/ucp/checkout-sessions/chk_1', [], '');
        $this->signatures()->check(new SignedMessage('GET', 'shop.example', '/', 'rest_route=/orillacart/v1/ucp/checkout-sessions/chk_1', $whole, ''), self::PROFILE);
    }

    public function testSignaturesOfAnotherKindArePassedOver(): void
    {
        foreach ([';tag="web-bot-auth"', ';alg="ecdsa-p256-sha256"'] as $parameter) {
            $signed = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, parameters: $parameter);

            self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($signed)), $parameter);
        }
    }

    /**
     * PLAN 1015: a signature made the Web Bot Auth way, with a key the agent's profile publishes, says who sent
     * the request. Covering only the host, it lets the request be taken as an unsigned one is, and no further.
     */
    public function testAWebBotAuthSignatureNamesTheSenderAndIsNoSignatureOfTheRequest(): void
    {
        $now = new MockClock('2026-12-15 10:00:00')->now()->getTimestamp();
        $signed = $this->agent->webBotAuth('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, $now - 5, $now + 300);

        self::assertFalse($this->signatures()->check($this->request($signed), self::PROFILE), 'taken, as an unsigned request is, and no proof of the request');
        $this->required = true;
        self::assertSame([401, 'signature_missing'], $this->refusal($this->request($signed)), 'not where the owner asks for signed requests');
        $this->required = false;
        try {
            $this->signatures()->check($this->request($signed), self::PROFILE, true);
            self::fail('what is answered to a signed request only is not answered to it');
        } catch (UcpError $e) {
            self::assertSame('signature_missing', $e->ucpCode);
        }

        self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('POST', 'other-shop.example', self::TARGET, '', $signed + self::HEADERS, self::BODY)), 'made for another shop');
        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request(['Signature-Agent' => 'sig1="https://someone-else.example/"'] + $signed)), 'naming another sender');
        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($this->agent->webBotAuth('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, $now - 600, $now - 1))), 'expired');
        self::assertSame([400, 'digest_mismatch'], $this->refusal($this->request($this->agent->webBotAuth('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, $now - 5, $now + 7 * 86400))), 'good for longer than a day: passed over, and nothing else signs the body');
        self::assertSame([401, 'key_not_found'], $this->refusal($this->request(self::agent('nobody')->webBotAuth('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, $now - 5, $now + 300))), 'a key the profile does not publish');
    }

    public function testAWebBotAuthSignatureOfTheWholeRequestCountsAsAnyOther(): void
    {
        $now = new MockClock('2026-12-15 10:00:00')->now()->getTimestamp();
        $this->required = true;
        foreach (['P-256', 'Ed25519'] as $curve) {
            $agent = self::agent('platform-' . $curve, $curve);
            $this->kept = $this->published = [$agent->jwk()];
            $signed = $agent->webBotAuth('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, $now - 5, $now + 300, true);

            self::assertNull($this->refusal($this->request($signed)), $curve);
            self::assertSame([401, 'signature_invalid'], $this->refusal(new SignedMessage('POST', 'shop.example', self::TARGET . '/chk_1/cancel', '', $signed + self::HEADERS, self::BODY)), 'sent to another address');
        }
    }

    public function testAnExpiredSignatureIsRefused(): void
    {
        $now = new MockClock('2026-12-15 10:00:00')->now()->getTimestamp();

        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, parameters: ';expires=' . ($now - 1)))));
        $this->signatures()->check($this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, parameters: ';created=' . ($now - 5) . ';expires=' . ($now + 60))), self::PROFILE);
    }

    /** PLAN 1093: a signature says when it was made, and holds a while: one copied off the wire is soon no good. */
    public function testASignatureSaysWhenItWasMadeAndHoldsAFewMinutesUnlessItSaysWhenItEnds(): void
    {
        $now = self::now();
        $sign = fn(string $parameters): SignedMessage => $this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY, parameters: $parameters));

        $this->agent->undated = true;
        self::assertSame([401, 'signature_invalid'], $this->refusal($sign('')), 'no created');
        $this->agent->undated = false;
        self::assertNull($this->refusal($sign(';created=' . ($now - 290))));
        self::assertSame([401, 'signature_invalid'], $this->refusal($sign(';created=' . ($now - 310))), 'older than five minutes, with no end said');
        self::assertNull($this->refusal($sign(';created=' . ($now - 3600) . ';expires=' . ($now + 60))), 'an end it says holds');
        self::assertSame([401, 'signature_invalid'], $this->refusal($sign(';created=' . ($now - 5) . ';expires=' . ($now + 2 * 86400))), 'but not for more than a day');
        self::assertSame([401, 'signature_invalid'], $this->refusal($sign(';created=' . ($now + 600))), 'made later than now');
    }

    /** @param 'P-256'|'P-384'|'Ed25519' $curve */
    private static function agent(string $keyId = 'platform-2026', string $curve = 'P-256'): SigningAgent
    {
        $agent = new SigningAgent($keyId, $curve);
        $agent->at = self::now();

        return $agent;
    }

    private static function now(): int
    {
        return new MockClock('2026-12-15 10:00:00')->now()->getTimestamp();
    }

    public function testASignedRequestSentAgainIsRefusedAndOneSignedAnewIsTaken(): void
    {
        $signed = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
        $this->signatures()->check($this->request($signed), self::PROFILE);

        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($signed)), 'a copy of the request, by whoever saw it on the way, is not the agent\'s');
        $this->signatures()->check($this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY)), self::PROFILE);
        self::assertCount(2, $this->used->kept, 'each kept until it would expire, by the digest of its bytes');
    }

    /** PLAN 1331: r with s and r with the order less s are one signature, whichever of them comes. */
    public function testAnEcdsaSignatureIsTakenOnceInWhicheverFormItIsWritten(): void
    {
        foreach (['P-256' => 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551', 'P-384' => 'ffffffffffffffffffffffffffffffffffffffffffffffffc7634d81f4372ddf581a0db248b0a77aecec196accc52973'] as $curve => $order) {
            $agent = self::agent('platform-' . $curve, $curve);
            $this->kept = $this->published = [$agent->jwk()];
            foreach ([false, true] as $otherFirst) {
                $signed = $agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
                $bytes = (string) base64_decode(substr($signed['Signature'], 6, -1), true);
                $half = intdiv(\strlen($bytes), 2);
                $written = ['Signature' => 'sig1=:' . base64_encode(substr($bytes, 0, $half) . self::less((string) hex2bin($order), substr($bytes, $half))) . ':'] + $signed;
                [$first, $second] = $otherFirst ? [$written, $signed] : [$signed, $written];

                self::assertTrue($this->signatures()->check($this->request($first), self::PROFILE), $curve . ': either form holds');
                self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($second)), $curve . ': and the other is the same signature');
            }
        }
    }

    /** The curve's order less s, both as bytes: the other s of the signature. */
    private static function less(string $order, string $s): string
    {
        $borrow = 0;
        for ($at = \strlen($s) - 1; $at >= 0; --$at) {
            $digit = \ord($order[$at]) - \ord($s[$at]) - $borrow;
            $borrow = (int) ($digit < 0);
            $s[$at] = \chr(($digit + 256) % 256);
        }

        return $s;
    }

    /** PLAN 1331: a request signed twice is taken once, with both signatures or with either. */
    public function testEveryWholeSignatureOfARequestIsTakenWithIt(): void
    {
        $one = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
        $two = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
        $both = [
            'Signature-Input' => $one['Signature-Input'] . ', ' . str_replace('sig1=', 'sig2=', $two['Signature-Input']),
            'Signature' => $one['Signature'] . ', ' . str_replace('sig1=', 'sig2=', $two['Signature']),
        ] + $one;

        self::assertTrue($this->signatures()->check($this->request($both), self::PROFILE));
        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($two)));
        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($one)));
    }

    public function testAKeyTheProfileGotSinceIsFoundByReadingItAnew(): void
    {
        $rotated = self::agent('platform-2027');
        $this->published[] = $rotated->jwk();

        $this->signatures()->check($this->request($rotated->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY)), self::PROFILE);

        self::assertSame(1, $this->readAnew);
    }

    public function testAKeyTheProfileDoesNotPublishIsRefused(): void
    {
        $stranger = self::agent('nobody');
        self::assertSame([401, 'key_not_found'], $this->refusal($this->request($stranger->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY))));

        // Another's key under the agent's key id: found, and not the one that signed.
        $forger = self::agent($this->agent->keyId);
        self::assertSame([401, 'signature_invalid'], $this->refusal($this->request($forger->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY))));
    }

    public function testAKeyOfAKindNotCheckedHereIsSaidSo(): void
    {
        $this->kept = $this->published = [['use' => 'enc'] + $this->agent->jwk()];

        self::assertSame([400, 'algorithm_unsupported'], $this->refusal($this->request($this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY))));
    }

    public function testOneGoodSignatureAmongOthersIsEnough(): void
    {
        $good = $this->agent->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
        $stranger = self::agent('nobody')->sign('POST', 'shop.example', self::TARGET, self::HEADERS, self::BODY);
        $both = [
            'Signature-Input' => str_replace('sig1=', 'other=', $stranger['Signature-Input']) . ', ' . $good['Signature-Input'],
            'Signature' => str_replace('sig1=', 'other=', $stranger['Signature']) . ', ' . $good['Signature'],
        ] + $good;

        $this->expectNotToPerformAssertions();
        $this->signatures()->check($this->request($both), self::PROFILE);
    }

    /** @param array<string, string> $signed */
    private function request(array $signed): SignedMessage
    {
        return new SignedMessage('POST', 'shop.example', self::TARGET, '', $signed + self::HEADERS, self::BODY);
    }

    /** @return array{int, string}|null the status and code it was refused with */
    private function refusal(SignedMessage $message): ?array
    {
        try {
            $this->signatures()->check($message, self::PROFILE);
        } catch (UcpError $e) {
            return [$e->status, $e->ucpCode];
        }

        return null;
    }

    private function signatures(): AgentSignatures
    {
        $profiles = new class ($this->keys(...)) implements PlatformProfiles {
            /** @param \Closure(bool): list<array<string, mixed>> $keys */
            public function __construct(private \Closure $keys) {}

            public function fetch(string $url): array
            {
                return [];
            }

            public function keys(string $url, bool $anew = false): array
            {
                return ($this->keys)($anew);
            }
        };
        $switch = new class (fn(): bool => $this->required) implements AgentCommerceSwitch {
            /** @param \Closure(): bool $required */
            public function __construct(private \Closure $required) {}

            public function on(): bool
            {
                return true;
            }

            public function set(bool $on): void {}

            public function signaturesRequired(): bool
            {
                return ($this->required)();
            }

            public function requireSignatures(bool $required): void {}

            public function whichPlatforms(): string
            {
                return self::ANY;
            }

            public function namedPlatforms(): array
            {
                return [];
            }

            public function choosePlatforms(string $which, array $hosts): void {}
        };

        return new AgentSignatures($profiles, $switch, new MockClock('2026-12-15 10:00:00'), $this->used);
    }

    /** @return list<array<string, mixed>> */
    private function keys(bool $anew): array
    {
        if ($anew) {
            ++$this->readAnew;
            $this->kept = $this->published;
        }

        return $this->kept;
    }
}
