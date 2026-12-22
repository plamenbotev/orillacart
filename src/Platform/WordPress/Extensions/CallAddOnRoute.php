<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The one action behind every add-on's route. Not a #[Route]: AddOnRoutes gives the routes at run time and names this
 * action for each. The kernel checked who calls before it; what the add-on throws past its refusals is logged and
 * answered as any error of the shop's.
 */
final readonly class CallAddOnRoute implements RequestHandlerInterface
{
    /** A route that says its own limit, counted alone. */
    private const string GUARD = 'addon_route';
    private const int LIMIT_SECONDS = 600;

    public function __construct(
        private AddOnRoutes $routes,
        private RateLimiter $limits,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $definition = RouteDefinition::fromRequest($request);
        $route = $this->routes->behind($definition) ?? throw HttpException::notFound();
        $userId = $this->authorization->userId();
        if ($route->limit !== null) {
            $wait = $this->limits->hit(self::GUARD, $route->key() . '|' . CallerKeys::caller($userId, $request->getServerParams()), [$route->limit, self::LIMIT_SECONDS]);
            if ($wait !== null) {
                throw HttpException::tooMany($wait);
            }
        }
        $body = $request->getParsedBody();
        $headers = [];
        foreach (array_keys($request->getHeaders()) as $name) {
            $headers[strtolower((string) $name)] = $request->getHeaderLine((string) $name);
        }
        try {
            $answer = $route->method->call([new Request(
                $request->getMethod(),
                array_filter(PathParameter::all($request, $definition), \is_string(...)),
                $request->getQueryParams(),
                \is_array($body) ? $body : [],
                (string) $request->getBody(),
                $headers,
                $userId,
            )]);
        } catch (Refused $e) {
            return $this->responder->error($e->status, 'orillacart_addon_refused', $e->getMessage());
        }

        return $answer === null ? $this->responder->noContent() : $this->responder->exact($answer);
    }
}
