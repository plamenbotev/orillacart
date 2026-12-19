<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Middleware;

use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\RouteAccess;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Lets a request reach its action only when the user holds the route's capability, and lets the answer out only when
 * the user also holds the rights its views name (#[Shows]).
 */
final readonly class AuthorizationMiddleware implements MiddlewareInterface
{
    public function __construct(private RouteAccess $access) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $route = RouteDefinition::fromRequest($request);
        $this->access->check($route, $request->getMethod());
        $response = $handler->handle($request);
        if (!$response->hasHeader(JsonResponder::SHOWS)) {
            return $response;
        }
        $this->access->checkShown($route, $request->getMethod(), array_values(array_filter(explode(',', $response->getHeaderLine(JsonResponder::SHOWS)), static fn(string $right): bool => $right !== '')));

        return $response->withoutHeader(JsonResponder::SHOWS);
    }
}
