<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Integrations;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use OrillaCart\Integrations\Application\Dto\AuthenticatedKey;
use OrillaCart\Integrations\Domain\ApiKeyScope;
use OrillaCart\Integrations\Infrastructure\ApiKeyScopeMiddleware;
use OrillaCart\Integrations\Infrastructure\WordPress\ApiKeyRequest;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A key reaches what its route lets keys reach, whatever the route's path.
 */
final class ApiKeyScopeMiddlewareTest extends TestCase
{
    public function testAKeyIsKeptFromARouteThatIsAManagersLoggedInOnly(): void
    {
        $route = new RouteDefinition('A', '/anything/with-secrets', ['GET'], 'manage_orillacart', 'wp_rest', keys: false);

        try {
            $this->process($route, 'GET', ApiKeyScope::ReadWrite);
            self::fail('A key reached a route kept from keys.');
        } catch (HttpException $e) {
            self::assertSame([403, 'orillacart_api_key_forbidden'], [$e->status, $e->errorCode]);
        }
        self::assertSame(200, $this->process($route, 'GET', null)->getStatusCode(), 'a manager logged in reaches it');
    }

    public function testAKeyReachesARouteOpenToKeysWithinItsScope(): void
    {
        $route = new RouteDefinition('A', '/api-keys-report', ['GET', 'PUT'], 'manage_orillacart', 'wp_rest');

        self::assertSame(200, $this->process($route, 'GET', ApiKeyScope::Read)->getStatusCode(), 'the path says nothing');
        $this->expectException(HttpException::class);
        $this->process($route, 'PUT', ApiKeyScope::Read);
    }

    public function testAnApplicationPasswordIsAnAppsTooAndIsKeptFromWhatKeysAre(): void
    {
        $kept = new RouteDefinition('A', '/anything/with-secrets', ['GET'], 'manage_orillacart', 'wp_rest', keys: false);
        $open = new RouteDefinition('A', '/orders', ['GET', 'PUT'], 'manage_orillacart', 'wp_rest');

        try {
            $this->process($kept, 'GET', null, password: true);
            self::fail('An application password reached a route kept from keys.');
        } catch (HttpException $e) {
            self::assertSame([403, 'orillacart_api_key_forbidden'], [$e->status, $e->errorCode]);
        }
        self::assertSame(200, $this->process($open, 'PUT', null, password: true)->getStatusCode(), 'what is open to keys is open to it');
    }

    private function process(RouteDefinition $route, string $method, ?ApiKeyScope $scope, bool $password = false): ResponseInterface
    {
        $keys = new ApiKeyRequest(new \OrillaCart\Tests\Fixtures\Shared\FixedStaffRoles());
        $keys->key = $scope === null ? null : new AuthenticatedKey(1, 1, $scope);
        $keys->password = $password;

        return new ApiKeyScopeMiddleware($keys)->process(
            new ServerRequest($method, $route->path)->withAttribute(RouteDefinition::ATTRIBUTE, $route),
            new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new Response();
                }
            },
        );
    }
}
