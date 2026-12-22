<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Assistant\Application\TakenToolNames;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Assistant\Infrastructure\AddOnToolSource;
use OrillaCart\Assistant\Infrastructure\RouteCaller;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * The add-ons' routes that say they are tools (Extension\Assistant\Tool), run as the shop's own are: through the HTTP
 * kernel, with its checks and the change log.
 */
final class AddOnRouteTools implements ToolSource
{
    /** @var array<string, AddedRoute>|null by the tool's name */
    private ?array $routes = null;

    /** @param iterable<ToolSource> $sources every source of tools */
    public function __construct(
        private readonly WordPressExtensions $extensions,
        private readonly RouteCaller $caller,
        #[AutowireIterator(ToolSource::TAG)]
        private readonly iterable $sources,
        private readonly LoggerInterface $logger,
    ) {}

    public function tools(): array
    {
        $tools = [];
        foreach ($this->routes() as $route) {
            $tool = $route->tool?->tool;
            if ($tool !== null) {
                $tools[] = new ToolDefinition($tool->name, $tool->title, $tool->description, $tool->inputSchema, $tool->readOnly, $tool->destructive, $tool->idempotent, $tool->risk, $tool->area, $tool->capability, true, $tool->unasked);
            }
        }

        return $tools;
    }

    public function run(ToolDefinition $tool, array $arguments, Caller $caller): ToolOutcome
    {
        $route = $this->routes()[$tool->name] ?? null;
        if ($route?->tool === null) {
            return ToolOutcome::refused("The shop no longer has the tool {$tool->name}.");
        }

        // The key the assistant came with is let in as far as this tool, though the route is closed to keys elsewhere.
        return $this->caller->call($route->tool->tool, $arguments, route: RouteDefinition::fromArray(['keys' => true] + $route->definition->toArray()));
    }

    public function route(string $tool): ?AddedRoute
    {
        return $this->routes()[$tool] ?? null;
    }

    /** @return array<string, AddedRoute> */
    private function routes(): array
    {
        if ($this->routes === null) {
            $this->routes = [];
            $taken = null;
            foreach ($this->extensions->routes() as $route) {
                if ($route->tool === null) {
                    continue;
                }
                $name = $route->tool->tool->name;
                $taken ??= TakenToolNames::of($this->sources, self::class, AddOnToolSource::class);
                if (isset($taken[$name]) || isset($this->routes[$name])) {
                    $this->logger->error('The assistant\'s tool "{tool}" of {route} is left out: there is one of that name.', ['tool' => $name, 'route' => $route->name]);
                    continue;
                }
                $this->routes[$name] = $route;
            }
        }

        return $this->routes;
    }
}
