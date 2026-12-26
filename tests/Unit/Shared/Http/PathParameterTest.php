<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use Nyholm\Psr7\ServerRequest;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use PHPUnit\Framework\TestCase;

/** WordPress gives a route's placeholders as the address had them: a code in other letters is percent-encoded there. */
final class PathParameterTest extends TestCase
{
    public function testAValueIsReadAsItWasMeant(): void
    {
        $request = new ServerRequest('DELETE', '/')->withAttribute('code', '%D0%9F%D0%A0');

        self::assertSame('ПР', PathParameter::string($request, 'code'));
        self::assertSame('SPRING', PathParameter::string($request->withAttribute('code', 'SPRING'), 'code'));
        self::assertSame('%D0', PathParameter::string($request->withAttribute(CsrfMiddleware::CHECKED, true)->withAttribute('code', '%D0'), 'code'), 'a request the shop built itself has it as it is');
    }
}
