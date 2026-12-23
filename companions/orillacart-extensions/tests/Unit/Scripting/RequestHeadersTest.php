<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\RequestHeaders;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** A route or a gateway names the headers webhooks are signed with, and never one that may be the caller's sign-in. */
final class RequestHeadersTest extends TestCase
{
    #[TestWith(['x-acme-signature'])]
    #[TestWith(['X-Acme-Signature'])]
    #[TestWith(['paddle-signature'])]
    #[TestWith(['x-square-hmacsha256-signature'])]
    #[TestWith(['x-docusign-signature-1'])]
    #[TestWith(['x-acme-hmac-sha256'])]
    #[TestWith(['x-sign'])]
    #[TestWith(['x-zendesk-webhook-signature-timestamp'])]
    #[TestWith(['x-slack-request-timestamp'])]
    #[TestWith(['x-shopify-topic'])]
    #[TestWith(['x-acme-webhook-id'])]
    #[TestWith(['stripe-signature'])]
    public function testARouteMayNameWhatAWebhookIsSignedWith(string $header): void
    {
        self::assertTrue(RequestHeaders::mayName($header));
    }

    #[TestWith(['cookie'])]
    #[TestWith(['authorization'])]
    #[TestWith(['proxy-authorization'])]
    #[TestWith(['x-wp-nonce'])]
    #[TestWith(['cf-access-jwt-assertion'])]
    #[TestWith(['x-forwarded-access-token'])]
    #[TestWith(['x-forwarded-user'])]
    #[TestWith(['x-amzn-oidc-data'])]
    #[TestWith(['x-api-key'])]
    #[TestWith(['x-session-id'])]
    #[TestWith(['signature'])]
    #[TestWith(["x-acme-signature\n"])]
    #[TestWith(['x_acme_signature'])]
    #[TestWith([''])]
    public function testNoOther(string $header): void
    {
        self::assertFalse(RequestHeaders::mayName($header));
        self::assertSame([], RequestHeaders::named(self::declaring([$header])));
        self::assertSame([], RequestHeaders::read([$header => 'secret'], RequestHeaders::named(self::declaring([$header]))));
    }

    public function testWhatIsNamedIsInLowerCaseOnceAndNoMoreThanTheMost(): void
    {
        self::assertSame(['x-acme-signature'], RequestHeaders::named(self::declaring(['X-Acme-Signature', 'x-acme-signature', 'user-agent', 5])));
        self::assertCount(RequestHeaders::MOST, RequestHeaders::named(self::declaring(['a-sig', 'b-sig', 'c-sig', 'd-sig', 'e-sig', 'f-sig'])));
        self::assertSame([], RequestHeaders::named(self::declaring('x-acme-signature')));
        self::assertSame([], RequestHeaders::named(['props' => []]));
    }

    /** @return array{props: array<string, mixed>} */
    private static function declaring(mixed $headers): array
    {
        return ['props' => ['headers' => $headers]];
    }
}
