<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Web\Answer;
use OrillaCart\Extension\Web\Requests;
use PHPUnit\Framework\TestCase;

/** An add-on's calls out through the shop (design 84, PLAN 1310). */
final class AddOnRequestsTest extends TestCase
{
    public function testTheServersOwnNetworkIsNotCalled(): void
    {
        foreach (['https://169.254.169.254/latest/meta-data/', 'https://10.0.0.5/'] as $url) {
            try {
                SiteWiring::get(Requests::class)->send('GET', $url, seconds: 1.0);
                self::fail($url);
            } catch (ProviderUnavailable $e) {
                self::assertNotSame('', $e->detail);
            }
        }
    }

    public function testAnAnswerIsGivenWholeAsItCame(): void
    {
        [$answer, $args] = $this->answered(['Content-Type' => 'text/plain', 'Location' => 'https://elsewhere.example.com/'], 'moved', 302);

        self::assertSame([302, 'moved', true], [$answer->status, $answer->body, $answer->whole]);
        self::assertSame('https://elsewhere.example.com/', $answer->headers['location'] ?? null, 'a redirect is an answer, not followed');
        self::assertSame(['POST', '{"a":1}', 0], [$args['method'] ?? null, $args['body'] ?? null, $args['redirection'] ?? null]);
    }

    public function testABodyCutAtTheMostTheShopReadsSaysSo(): void
    {
        [$answer] = $this->answered([], str_repeat('a', Requests::MOST_BYTES), 200);

        self::assertFalse($answer->whole);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{Answer, array<mixed>}
     */
    private function answered(array $headers, string $body, int $status): array
    {
        $sent = [];
        $give = static function (mixed $pre, mixed $args) use (&$sent, $headers, $body, $status): array {
            $sent = (array) $args;

            return ['headers' => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary($headers), 'body' => $body, 'response' => ['code' => $status, 'message' => ''], 'cookies' => [], 'filename' => null];
        };
        add_filter('pre_http_request', $give, 10, 2);
        try {
            return [SiteWiring::get(Requests::class)->send('POST', 'https://api.example.com/in', ['Accept' => 'text/plain'], '{"a":1}'), $sent];
        } finally {
            remove_filter('pre_http_request', $give, 10);
        }
    }
}
