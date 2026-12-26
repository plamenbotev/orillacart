<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Platform\WordPress\Extensions\AddOnRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What an add-on's call out may not be; what it answers is AddOnRequestsTest's of the integration tests. */
final class AddOnRequestsTest extends TestCase
{
    /** @param array<string, string> $headers */
    #[DataProvider('refused')]
    public function testWhatIsNoRequestIsRefusedBeforeItLeaves(string $method, string $url, array $headers): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AddOnRequests()->send($method, $url, $headers);
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function refused(): iterable
    {
        yield 'an unknown method' => ['TRACE', 'https://api.example.com', []];
        yield 'no https' => ['GET', 'http://api.example.com', []];
        yield 'a file' => ['GET', 'file:///etc/passwd', []];
        yield 'no address' => ['GET', 'api.example.com', []];
        yield 'a second header in a value' => ['GET', 'https://api.example.com', ['X-Name' => "a\r\nX-Admin: 1"]];
        yield 'a second header in a name' => ['GET', 'https://api.example.com', ["X-Name: a\nX-Admin" => '1']];
        yield 'the site asked for, another than the address says' => ['GET', 'https://api.example.com', ['hOsT' => 'other.example.com']];
        yield 'how the request travels' => ['GET', 'https://api.example.com', ['Transfer-Encoding' => 'chunked']];
        yield 'a word for the proxy' => ['GET', 'https://api.example.com', ['Proxy-Authorization' => 'Basic x']];
        yield 'a name that ends in a line break' => ['GET', 'https://api.example.com', ["X-Name\n" => '1']];
    }
}
