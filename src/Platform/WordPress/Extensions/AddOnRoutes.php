<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\Http\Routing\DynamicRoutes;
use OrillaCart\Shared\Http\Routing\RouteDefinition;

/** The add-ons' routes (Registry::add() and route(), design 84), for the site's REST API. */
final readonly class AddOnRoutes implements DynamicRoutes
{
    public function __construct(private WordPressExtensions $extensions) {}

    /** @return list<RouteDefinition> */
    public function routes(): array
    {
        return array_map(static fn(AddedRoute $route): RouteDefinition => $route->definition, $this->extensions->routes());
    }

    /** What answers a route it gave; null when its add-on is no longer there. */
    public function behind(RouteDefinition $definition): ?AddedRoute
    {
        return array_find($this->extensions->routes(), static fn(AddedRoute $route): bool => $route->definition->path === $definition->path && $route->definition->methods === $definition->methods && $route->definition->requirements === $definition->requirements);
    }
}
