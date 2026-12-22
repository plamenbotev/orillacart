<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Shared\Http\Routing\Route as ShopRoute;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Security\Capability;

/** A route an add-on's method answers, as the shop's kernel knows its own. */
final readonly class AddedRoute
{
    public const string PREFIX = '/addons';
    /** What anyone may change passes the site's human check and is counted (TransientRateLimiter has the limit). */
    public const string GUARD = 'addon_public';
    private const int MOST_LIMIT = 100_000;

    private function __construct(
        public RouteDefinition $definition,
        public AddedMethod $method,
        public ?int $limit,
    ) {}

    /** @throws \LogicException for a route said wrongly, or one whose right no add-on brought */
    public static function of(Route $says, AddedMethod $method, RegisteredParts $parts): self
    {
        if (!\in_array($says->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new \LogicException(\sprintf('The route of %s() has the method "%s", not GET, POST, PUT, PATCH or DELETE.', $method->name(), $says->method));
        }
        if (preg_match('#^/[a-z][a-z0-9-]*(/([A-Za-z0-9_-]+|\{[A-Za-z_][A-Za-z0-9_]{0,31}\}))+\z#', $says->path) !== 1) {
            throw new \LogicException(\sprintf('The route "%s" of %s() is not the add-on\'s own name and a path below it, such as /bookings/appointments/{id}.', $says->path, $method->name()));
        }
        preg_match_all('/\{(\w+)\}/', $says->path, $names);
        if (array_unique($names[1]) !== $names[1]) {
            throw new \LogicException(\sprintf('The route "%s" of %s() has two parts of one name.', $says->path, $method->name()));
        }
        if ($says->limit !== null && ($says->limit < 1 || $says->limit > self::MOST_LIMIT)) {
            throw new \LogicException(\sprintf('The limit of the route "%s" of %s() is not 1 to %d.', $says->path, $method->name(), self::MOST_LIMIT));
        }
        $changes = $says->method !== 'GET';

        return new self(
            new RouteDefinition(
                CallAddOnRoute::class,
                self::PREFIX . $says->path,
                [$says->method],
                self::capability($says, $method, $parts),
                'wp_rest',
                guard: $changes && $says->access === Access::Anyone ? self::GUARD : null,
                changes: $changes,
            ),
            $method,
            $says->limit,
        );
    }

    /** Two routes of one key would take the same calls. */
    public function key(): string
    {
        return $this->definition->methods[0] . ' ' . preg_replace('/\{\w+\}/', '{}', $this->definition->path);
    }

    private static function capability(Route $says, AddedMethod $method, RegisteredParts $parts): string
    {
        if (\is_string($says->access)) {
            // Not a full manager's alone instead: the author would think staff may, and the owner could give no one the right.
            return isset($parts->staffRights[$says->access])
                ? Capability::added($says->access)
                : throw new \LogicException(\sprintf('The route "%s" of %s() names the staff right "%s", which no add-on brought: register it first, with Registry::staffRight().', $says->path, $method->name(), $says->access));
        }

        return match ($says->access) {
            Access::Anyone => ShopRoute::PUBLIC,
            Access::Customer => Capability::ACCOUNT,
            default => Capability::named($says->access->value) ?? Capability::MANAGE_SHOP,
        };
    }
}
