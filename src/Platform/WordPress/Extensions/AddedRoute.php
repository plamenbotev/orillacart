<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Shared\Http\Routing\RouteDefinition;

/** A route an add-on answers, as the shop's kernel knows its own. */
final readonly class AddedRoute
{
    public const string PREFIX = '/addons';
    /** What anyone may change passes the site's human check and is counted (TransientRateLimiter has the limit). */
    public const string GUARD = 'addon_public';
    /** The human check alone, of a route that counts its callers itself: a guard with no limit, unless a site's filter gives it one. */
    public const string GUARD_COUNTS_ITSELF = 'addon_counted';
    /** How often in ten minutes one server may call what is a server's, unless the route says or counts itself. */
    private const int SERVER_LIMIT = 1200;
    private const int MOST_LIMIT = 100_000;
    /** A {name} begins with a letter, so that none is one of the shop's own on the request. */
    private const string PATH = '#^/[a-z][a-z0-9-]*(/([A-Za-z0-9_.-]|\{[A-Za-z][A-Za-z0-9_]{0,31}\})+)*\z#';

    /** @param \Closure(Request): mixed $answer */
    private function __construct(
        public RouteDefinition $definition,
        public \Closure $answer,
        public string $name,
        public ?int $limit,
        public ?AddedTool $tool,
    ) {}

    /**
     * Adds the route to what is registered.
     *
     * @param \Closure(Request): mixed $answer
     * @param string                   $name where it is answered, for the log and whoever reads a refusal
     * @param (\Closure(array<string, mixed>): mixed)|null $describe what says in words what the assistant's call would do
     *
     * @throws \LogicException for a route said wrongly, one there is already, or one whose right no add-on brought
     */
    public static function add(Route $says, \Closure $answer, string $name, ?Tool $tool, ?\Closure $describe, RegisteredParts $parts): void
    {
        if (!\in_array($says->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new \LogicException(\sprintf('The route of %s has the method "%s", not GET, POST, PUT, PATCH or DELETE.', $name, $says->method));
        }
        if (preg_match(self::PATH, $says->path) !== 1) {
            throw new \LogicException(\sprintf('The route "%s" of %s is not the add-on\'s own name, alone or with a path below it, such as /bookings/appointments/{id}.', $says->path, $name));
        }
        preg_match_all('/\{(\w+)\}/', $says->path, $names);
        if (array_unique($names[1]) !== $names[1]) {
            throw new \LogicException(\sprintf('The route "%s" of %s has two parts of one name.', $says->path, $name));
        }
        foreach ($says->patterns as $part => $pattern) {
            if (!\in_array($part, $names[1], true) || !self::isPattern($pattern)) {
                throw new \LogicException(\sprintf('The pattern "%s" of the route "%s" of %s is for a part the path does not have, or is no regular expression the shop can use: no # or @, and no group with a name.', $part, $says->path, $name));
            }
        }
        if ($says->limit !== null && ($says->limit < 1 || $says->limit > self::MOST_LIMIT)) {
            throw new \LogicException(\sprintf('The limit of the route "%s" of %s is not 1 to %d.', $says->path, $name, self::MOST_LIMIT));
        }
        $unsafe = $says->method !== 'GET';
        $public = $unsafe && $says->access === Access::Anyone;
        $server = $says->access === Access::Server;
        if ($says->countsItself && !$public && !($unsafe && $server)) {
            throw new \LogicException(\sprintf('The route "%s" of %s counts its callers itself, which only one by which anyone, or a server, may change something does.', $says->path, $name));
        }
        $definition = new RouteDefinition(
            CallAddOnRoute::class,
            self::PREFIX . $says->path,
            [$says->method],
            AddedAccess::capability($says->access, \sprintf('The route "%s" of %s', $says->path, $name), $parts),
            'wp_rest',
            $says->patterns,
            signed: $server,
            guard: $public ? ($says->countsItself ? self::GUARD_COUNTS_ITSELF : self::GUARD) : null,
            changes: $unsafe && $says->changes,
            keys: $says->keys,
        );
        $key = self::keyOf($definition);
        if (isset($parts->routes[$key])) {
            throw new \LogicException(\sprintf('The route "%s %s" of %s is answered by %s already.', $says->method, $says->path, $name, $parts->routes[$key]->name));
        }
        $parts->routes[$key] = new self($definition, $answer, $name, $says->limit ?? ($unsafe && $server && !$says->countsItself ? self::SERVER_LIMIT : null), $tool === null ? null : AddedTool::of($tool, $definition, $describe, $name));
    }

    /** Two routes of one key would take the same calls. */
    public function key(): string
    {
        return self::keyOf($this->definition);
    }

    private static function keyOf(RouteDefinition $definition): string
    {
        return $definition->methods[0] . ' ' . preg_replace_callback('/\{(\w+)\}/', static fn(array $name): string => '{' . ($definition->requirements[$name[1]] ?? '') . '}', $definition->path);
    }

    /** Whether it stands on its own as a part of the path's: WordPress puts it between @, the assistant's call between #. */
    private static function isPattern(string $pattern): bool
    {
        return $pattern !== '' && preg_match('/[#@]|\(\?(P|<[A-Za-z_]|\')/', $pattern) === 0 && @preg_match('#' . $pattern . '#', '') !== false;
    }
}
