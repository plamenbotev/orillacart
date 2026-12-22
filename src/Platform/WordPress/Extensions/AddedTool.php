<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Assistant\Application\Dto\RouteTool;
use OrillaCart\Assistant\Application\InputSchemas;
use OrillaCart\Assistant\Application\RouteTools;
use OrillaCart\Assistant\Infrastructure\AddOnToolSource;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Routing\Tool as ShopTool;

/** An add-on's route as one of the assistant's tools, held to the rules of the shop's own (RouteTools). */
final readonly class AddedTool
{
    /** @param (\Closure(array<string, mixed>): mixed)|null $describe */
    private function __construct(public RouteTool $tool, public ?\Closure $describe) {}

    /**
     * @param (\Closure(array<string, mixed>): mixed)|null $describe
     *
     * @throws \LogicException for a tool said wrongly
     */
    public static function of(Tool $says, RouteDefinition $route, ?\Closure $describe, string $name): self
    {
        $method = $route->methods[0];
        $readOnly = !$route->changes;
        // The first part of the path is the add-on's name: /addons/parcel-co/… is Parcel Co's.
        $addOn = ucwords(str_replace('-', ' ', explode('/', $route->path)[2]));
        $shops = new ShopTool($says->name, $says->description, $says->risk, unasked: $says->unasked);
        $risk = RouteTools::risk($shops, $method, $readOnly);
        $schema = $says->input ?? InputSchemas::forRoute($route->path, $route->requirements, null);
        $properties = \is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $placeholders = InputSchemas::placeholders($route->path, null);
        $input = \count($properties) === \count($placeholders) ? null : ($method === 'GET' ? 'query' : 'body');
        if ($says->file) {
            $schema = InputSchemas::withFile($schema);
        }
        $problem = match (true) {
            !$route->isStaff() => 'its route is not for staff, whom the assistant works for',
            !AddOnToolSource::prefixed($says->name, $addOn) => 'its name does not begin with the add-on\'s (' . implode(' or ', AddOnToolSource::prefixes($addOn)) . ')',
            trim($says->title) === '' || trim($says->description) === '' => 'it has no title or no description',
            $readOnly && ($says->risk !== null || $says->unasked !== null) => 'its route changes nothing, so it has no risk',
            $says->file && $method === 'GET' => 'its route is a GET, which takes no file',
            ($schema['type'] ?? null) !== 'object' => 'its input is not the schema of an object',
            array_diff($placeholders, array_keys($properties)) !== [] => 'its input leaves out a part of the path',
            default => null,
        };
        if ($problem !== null) {
            throw new \LogicException(\sprintf('The assistant\'s tool "%s" of %s cannot be: %s.', $says->name, $name, $problem));
        }

        return new self(new RouteTool(
            $says->name,
            $says->title,
            $says->description,
            $addOn,
            $method,
            $route->path,
            $placeholders,
            $input,
            $schema,
            $readOnly,
            $risk !== null,
            $readOnly || \in_array($method, ['PUT', 'DELETE'], true),
            $risk,
            $route->capability,
            $says->file,
            unasked: $says->unasked,
        ), $describe);
    }
}
