<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Packages\Application\Dto\LoadedPackage;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Shared\Security\Capability;

/**
 * The `route METHOD "/path" { who } fn(request)` declarations of the enabled extensions as REST routes
 * under `/addons/x/<extension>/…`, on the shop's registry as any plugin's: authorization, nonce, guards, the change
 * log are the shop's. A stopped extension keeps its routes, which answer 503, so a caller learns why rather than meeting a 404.
 *
 * @phpstan-type Declaration array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}
 */
final class ScriptedRoutes
{
    /** Below the add-ons' routes of the shop's REST API: /addons/x/<extension>/…. */
    public const string PREFIX = '/x/';
    /** The paths the shop takes: of letters, digits, _, -, . and {names} that begin with a letter. */
    private const string PATH = '#^(/([A-Za-z0-9_.-]|\{[A-Za-z][A-Za-z0-9_]{0,31}\})+)+\z#';
    /** Each extension's public routes that change something, per caller (ExtensionLimits has the limit). */
    public const string GUARD_PUBLIC = 'extension_public';
    /** A route that declares its own `limit`, counted alone. */
    public const string GUARD_ROUTE = 'extension_route';
    /** The window a route's own `limit` counts in. */
    public const int LIMIT_SECONDS = 600;
    /** The most a route's own `limit` may be, and the longest its `cache` is kept. */
    public const int MOST_LIMIT = 100000;
    public const int LONGEST_CACHE = 3600;
    /** @var array<string, array{LoadedPackage, Declaration}>|null by method and path */
    private ?array $handlers = null;

    public function __construct(private readonly PackageService $packages) {}

    /** Whether the extension a route is of is stopped now: asked of its row, not of the list it was registered from. */
    public function stopped(string $slug): bool
    {
        return $this->packages->isStopped($slug);
    }

    /**
     * The routes of the enabled and the stopped extensions, as the shop's registry takes them.
     *
     * @return list<array{LoadedPackage, Route}>
     */
    public function routes(): array
    {
        // Read anew each time the shop asks what is registered: one enabled since is in, one uninstalled is out.
        $this->handlers = null;
        $routes = [];
        foreach ($this->handlers() as $key => [$loaded, $declaration]) {
            [$method, $path] = explode(' ', $key, 2);
            $access = match (self::who($declaration)) {
                'public' => Access::Anyone,
                'account' => Access::Customer,
                default => self::staffOf($declaration),
            };
            // A visitor's form passes the site's human check; the callers of one are counted extension by extension
            // (ScriptedRouteHandler), reads and signed-in callers not at all.
            $routes[] = [$loaded, new Route($method, $path, $access, keys: true, countsItself: $access === Access::Anyone && $method !== 'GET')];
        }

        return $routes;
    }

    /**
     * The extension and declaration a request is for.
     *
     * @return array{LoadedPackage, Declaration}|null
     */
    public function handler(string $method, string $path): ?array
    {
        return $this->handlers()[$method . ' ' . $path] ?? null;
    }

    /**
     * The routes for managers of the extensions that run, for the assistant's tools: each with its method and its
     * path within the extension (`/refunds/{id}`).
     *
     * @return list<array{LoadedPackage, Declaration, string, string}>
     */
    public function manager(): array
    {
        $routes = [];
        foreach ($this->handlers() as $key => [$loaded, $declaration]) {
            if ($loaded->state !== PackageState::Enabled) {
                continue;
            }
            if (self::who($declaration) !== 'manager') {
                continue;
            }
            [$method, $full] = explode(' ', $key, 2);
            $within = substr($full, \strlen(self::PREFIX . $loaded->slug));
            $routes[] = [$loaded, $declaration, $method, $within === '' ? '/' : $within];
        }

        return $routes;
    }

    /**
     * The right a route, screen or tool of the staff needs (`right: view_orders`, design 78): the one it names by
     * its word, and everything (a full manager) when it names none or one the shop does not have.
     *
     * @param array{props: array<string, mixed>, ...} $declaration
     */
    public static function rightOf(array $declaration): string
    {
        $right = $declaration['props']['right'] ?? null;
        $right = \is_array($right) ? ($right['$spec'] ?? null) : $right;

        return (\is_string($right) ? Capability::named($right) : null) ?? Capability::MANAGE_SHOP;
    }

    /**
     * The staff a route is for, by its `right`: only a right of the staff's, so that no word a script writes opens it
     * to customers or visitors.
     *
     * @param array{props: array<string, mixed>, ...} $declaration
     */
    private static function staffOf(array $declaration): Access
    {
        $right = array_find(Access::cases(), static fn(Access $access): bool => Capability::named($access->value) === self::rightOf($declaration));

        return $right ?? Access::FullManager;
    }

    /**
     * Who calls, as a script is told: `manager` is a full manager, `rights` the words of the rights they hold.
     *
     * @param \Closure(string): bool $holds whether the caller holds a capability
     *
     * @return array{id: ?int, logged_in: bool, manager: bool, rights: list<string>}
     */
    public static function user(?int $userId, \Closure $holds): array
    {
        return [
            'id' => $userId,
            'logged_in' => $userId !== null,
            'manager' => $holds(Capability::MANAGE_SHOP),
            'rights' => array_values(array_filter(Capability::words(), static fn(string $word): bool => $holds((string) Capability::named($word)))),
        ];
    }

    /**
     * Whom a route is for: public, account or manager.
     *
     * @param Declaration $declaration
     */
    public static function who(array $declaration): string
    {
        $who = $declaration['props']['who'] ?? null;
        $who = \is_array($who) ? ($who['$spec'] ?? 'manager') : ($who ?? 'manager');

        return \in_array($who, ['public', 'account'], true) ? $who : 'manager';
    }

    /**
     * A public route's own limit (`limit: 20` in 10 minutes, or `limit: none`): null for the shop's, false for none.
     *
     * @param Declaration $declaration
     */
    public static function limitOf(array $declaration): int|false|null
    {
        $limit = self::word($declaration['props']['limit'] ?? null);
        if ($limit === 'none') {
            return false;
        }

        return \is_int($limit) && $limit >= 1 && $limit <= self::MOST_LIMIT ? $limit : null;
    }

    /**
     * How long a public GET route's answer to a visitor is kept (`cache: 300`, seconds); 0 when it is not.
     *
     * @param Declaration $declaration
     */
    public static function cacheOf(array $declaration): int
    {
        $seconds = self::word($declaration['props']['cache'] ?? null);

        return \is_int($seconds) && $seconds >= 1 && $seconds <= self::LONGEST_CACHE ? $seconds : 0;
    }

    /** A property as written: a bare word as its text, a number as it is. */
    private static function word(mixed $value): mixed
    {
        if (\is_array($value)) {
            $value = $value['$spec'] ?? null;
        }
        if (\is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        return $value;
    }

    /** Whether the shop can answer a route of this path. */
    public static function takes(string $path): bool
    {
        preg_match_all('/\{(\w+)\}/', $path, $names);

        return ($path === '/' || preg_match(self::PATH, $path) === 1) && array_unique($names[1]) === $names[1];
    }

    /**
     * Two paths that differ only in the names of their parts are one address: the first declared answers it.
     *
     * @return array<string, array{LoadedPackage, Declaration}>
     */
    private function handlers(): array
    {
        if ($this->handlers !== null) {
            return $this->handlers;
        }
        $this->handlers = [];
        $taken = [];
        foreach ($this->packages->loaded(PackageState::Stopped) as $loaded) {
            foreach ($loaded->manifest->ofKind('route') as $declaration) {
                $method = strtoupper($declaration['words'][0] ?? 'GET');
                if (!\in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true) || $declaration['handler'] === null) {
                    continue;
                }
                $path = '/' . trim((string) $declaration['name'], '/');
                if (!self::takes($path)) {
                    continue;
                }
                $key = $method . ' ' . self::PREFIX . $loaded->slug . ($path === '/' ? '' : $path);
                $address = (string) preg_replace('/\{\w+\}/', '{}', $key);
                if (($taken[$address] ?? $key) !== $key) {
                    continue;
                }
                $taken[$address] = $key;
                $this->handlers[$key] = [$loaded, $declaration];
            }
        }

        return $this->handlers;
    }
}
