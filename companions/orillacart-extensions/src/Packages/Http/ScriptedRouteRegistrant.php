<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRouteTool;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;

/** Gives the shop the routes the extensions declare, and those of managers as tools of the assistant's. */
final readonly class ScriptedRouteRegistrant
{
    /** @param \Closure(): ScriptedRouteAnswers $answers made when a route is called */
    public function __construct(
        private ScriptedRoutes $routes,
        private ScriptedRouteHandler $handler,
        private CallerRights $rights,
        private PackageService $packages,
        private \Closure $answers,
    ) {}

    public function register(Registry $registry): void
    {
        foreach ($this->routes->routes() as [$loaded, $route]) {
            try {
                $registry->route($route, fn(Request $request): Answer => ($this->answers)()->answer($request, $route->path));
            } catch (\LogicException $e) {
                // One route the shop cannot take does not keep the others from registering.
                $this->packages->couldNotStart($loaded->slug, \sprintf('The route %s %s cannot be registered: %s', $route->method, $route->path, $e->getMessage()));
            }
        }
        foreach ($this->routes->manager() as [$loaded, $declaration, $method, $path]) {
            if (($declaration['props']['tool'] ?? true) !== false) {
                $registry->assistantTool(new ScriptedRouteTool($loaded, $declaration, $method, $path, $this->handler, $this->rights));
            }
        }
    }
}
