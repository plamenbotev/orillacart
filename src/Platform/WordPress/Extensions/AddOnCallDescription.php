<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\DescribesCalls;
use OrillaCart\Extension\Assistant\ToolRefused;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Log\LoggerInterface;

/** What a call of an add-on's tool would do, in the add-on's words: a route's (Extension\Assistant\Tool), or a tool of its own that DescribesCalls. */
final readonly class AddOnCallDescription implements CallDescription
{
    public function __construct(
        private AddOnRouteTools $routes,
        private InstalledExtensions $extensions,
        private LoggerInterface $logger,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        $describe = $tool->addOn ? $this->describing($tool->name) : null;
        try {
            $said = $describe === null ? null : $describe($arguments);
        } catch (ToolRefused $e) {
            throw new CallRefused($e->getMessage(), previous: $e);
        } catch (\Throwable $e) {
            $this->logger->error('The add-on could not say what the tool {tool} would do: {message}', ['tool' => $tool->name, 'message' => $e->getMessage(), 'exception' => $e]);

            return null;
        }

        return \is_string($said) && trim($said) !== '' ? $said : null;
    }

    /** @return (\Closure(array<string, mixed>): mixed)|null */
    private function describing(string $tool): ?\Closure
    {
        $route = $this->routes->route($tool);
        if ($route !== null) {
            return $route->tool?->describe;
        }
        $own = array_find($this->extensions->assistantTools(), static fn(AssistantTool $own): bool => $own->name() === $tool);

        return $own instanceof DescribesCalls ? $own->describe(...) : null;
    }
}
