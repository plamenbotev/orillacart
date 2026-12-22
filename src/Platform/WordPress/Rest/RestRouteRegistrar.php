<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Rest;

use OrillaCart\Integrations\Application\OAuthEndpoints;
use OrillaCart\Platform\WordPress\Languages\RequestLanguage;
use OrillaCart\Platform\WordPress\Registrar;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Routing\DynamicRoutes;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\RouteAccess;
use OrillaCart\Shared\Security\Capability;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Registers every route with the WordPress REST API under orillacart/v1.
 *
 * Access is checked twice with the same RouteAccess rule: WordPress runs it as the permission callback
 * before anything of ours is built, and the HTTP kernel runs it again for every request it handles,
 * so neither layer depends on the other being in place.
 */
final readonly class RestRouteRegistrar implements Registrar
{
    /**
     * @param \Closure(): RestBridge $bridge built only when a route is called
     */
    public function __construct(
        private RouteCollection $routes,
        private RouteAccess $access,
        #[AutowireServiceClosure(RestBridge::class)]
        private \Closure $bridge,
        private OAuthEndpoints $oauth,
        private RequestLanguage $language,
        /** @var iterable<DynamicRoutes> */
        #[AutowireIterator(DynamicRoutes::TAG)]
        private iterable $dynamic = [],
    ) {}

    public function register(): void
    {
        add_action('rest_api_init', $this->registerRoutes(...));
        add_filter('rest_post_dispatch', $this->challenge(...), 10, 3);
        add_filter('rest_pre_serve_request', $this->sendAsIs(...), 10, 3);
    }

    /**
     * A 401 from the shop's routes says how to authenticate (RFC 9110): with an API key as a bearer token. The
     * permission callback and a refused key answer before the kernel does, so it is added here. MCP clients
     * read it to know a key is needed.
     */
    private function challenge(mixed $response, mixed $server, mixed $request): mixed
    {
        if ($response instanceof \WP_HTTP_Response && $response->get_status() === 401 && $request instanceof \WP_REST_Request
            && str_starts_with($request->get_route(), '/' . RouteCollection::REST_NAMESPACE . '/')) {
            // The MCP endpoint names its OAuth server too (RFC 9728), when the site can offer OAuth.
            $mcp = $request->get_route() === '/' . RouteCollection::REST_NAMESPACE . '/mcp' && $this->oauth->issuer() !== null;
            $response->header('WWW-Authenticate', 'Bearer realm="OrillaCart"' . ($mcp ? ', resource_metadata="' . $this->oauth->protectedResource() . '"' : ''));
        }

        return $response;
    }

    /** Sends a file or a plain text as it is: WordPress has sent the headers, and would write the body as JSON. */
    private function sendAsIs(mixed $served, mixed $result, mixed $request): mixed
    {
        if ($served === true || !$result instanceof SentAsIs) {
            return $served;
        }
        $body = $result->get_data();
        if (\is_string($body) && (!$request instanceof \WP_REST_Request || $request->get_method() !== 'HEAD')) {
            echo $body;
        }

        return true;
    }

    private function registerRoutes(): void
    {
        // WordPress keys REST endpoints by pattern, so routes sharing a path register together.
        $byPattern = [];
        foreach ($this->routes->all() as $route) {
            $byPattern[$route->pattern()][] = $route;
        }
        // The routes known at run time (the scripted extensions') join the compiled ones.
        foreach ($this->dynamic as $source) {
            foreach ($source->routes() as $route) {
                $byPattern[$route->pattern()][] = $route;
            }
        }

        foreach ($byPattern as $routes) {
            register_rest_route(
                RouteCollection::REST_NAMESPACE,
                $routes[0]->pattern(),
                array_map($this->endpoint(...), $routes),
            );
        }
    }

    /**
     * @return array{methods: string, callback: callable, permission_callback: callable}
     */
    private function endpoint(RouteDefinition $route): array
    {
        return [
            'methods' => implode(', ', $route->methods),
            // In the language of the storefront page that called, which the request's URL does not carry. The
            // admin's screens work in the site's language: the header is not theirs to send.
            'callback' => fn(\WP_REST_Request $request): \WP_REST_Response => $this->language->around(
                self::storefront($route) ? $request->get_header(RequestLanguage::HEADER) : null,
                fn(): \WP_REST_Response => ($this->bridge)()->handle($route, $request),
            ),
            'permission_callback' => fn(\WP_REST_Request $request): true|\WP_Error => $this->permission($route, $request->get_method()),
        ];
    }

    /** A route the storefront's pages call: a visitor's, or a logged-in customer's. */
    private static function storefront(RouteDefinition $route): bool
    {
        return \in_array($route->capability, [Route::PUBLIC, Capability::ACCOUNT], true);
    }

    private function permission(RouteDefinition $route, string $method): true|\WP_Error
    {
        try {
            $this->access->check($route, $method);
        } catch (HttpException $e) {
            return new \WP_Error($e->errorCode, $e->getMessage(), ['status' => $e->status]);
        }

        return true;
    }
}
