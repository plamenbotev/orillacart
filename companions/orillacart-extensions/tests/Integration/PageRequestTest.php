<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Infrastructure\WordPress\PageRequest;
use PHPUnit\Framework\TestCase;

/** What of a page's address an extension's handler gets, on the site and in the admin alike. */
final class PageRequestTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function testOnlyTheExtensionsOwnParametersReachIt(): void
    {
        $_GET = ['page' => 'orillacart-extension', 'member' => ' 12 <b>', 'tags' => ['a', ['b']], '_wpnonce' => 'secret', '7' => 'x'];

        $request = PageRequest::of('/loyalty', ['page']);

        self::assertSame(['member' => '12', 'tags' => ['a', '']], $request['query'], 'no nonce, and not the screen\'s own parameter');
        self::assertSame(['GET', '/loyalty'], [$request['method'], $request['path']]);
    }
}
