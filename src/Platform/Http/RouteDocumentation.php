<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Http;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\AddedRoute;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Security\TransientRateLimiter;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Routing\RouteInputs;
use OrillaCart\Shared\Http\Routing\RuleWords;
use OrillaCart\Shared\Security\Capability;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The shop's REST routes as documentation, read from the routes themselves: each route's methods, who may call
 * it, its rate limit and nonce, what its action says it does, and the fields its body or query takes, with their
 * rules, from the DTO the action maps the request to. The routes of OrillaCart Extensions are among them, read from what
 * it registers. docs/rest-api.md is what markdown() writes (bin/rest-docs),
 * and a test fails when it falls behind the code.
 */
final readonly class RouteDocumentation
{
    private const string ADD_ONS = 'documented.add_ons';
    private const string INTRO = <<<'MD'
        # The shop's REST API

        Written by `bin/rest-docs` from the routes themselves; do not edit by hand.

        Every route is under `/wp-json/orillacart/v1` (or `?rest_route=/orillacart/v1/…` without pretty permalinks).
        Bodies are JSON; field names are in snake_case. Answers are JSON, as the shop's screens read them.

        ## Who may call a route

        - **Anyone**: the storefront's routes (the cart, checkout, receipts, reviews). Changes need a nonce:
          `GET /session` gives a visitor one, never cached; send it as `X-OrillaCart-Nonce` (not `X-WP-Nonce`,
          which WordPress checks for its own).
        - **Logged-in customers** and **shop managers**: with WordPress's login cookie and a nonce
          (`X-WP-Nonce`, `wp_create_nonce('wp_rest')`), as the shop's screens do.
        - **Integrations**: with an API key from Shop → Integrations, `Authorization: Bearer oc_…` (or
          `X-OrillaCart-Key` where the host drops `Authorization`), acting as the shop manager who made it. A
          read-only key changes nothing. Keys need no nonce. WordPress's application passwords (Basic auth) work
          too.

        ## Languages

        On a site in several languages (Polylang, WPML) a call is answered in the language of
        `X-OrillaCart-Locale` (a WordPress locale such as `de_DE`) when the site offers it, else in the default one:
        the names of products, attributes, shipping and payment methods, the products a search finds (by their
        words in it), and an order's language for its emails. The storefront sends its page's, and the assistant's
        endpoint takes it too. Admin routes take and give every language in `translations`.

        ## Errors

        `{"code": "orillacart_…", "message": "…", "data": {"status": 422}}`, with `data.violations`
        (`[{"field", "message"}]`) for fields that are not valid. 401: log in, or a key the shop has not;
        403: not allowed, or the nonce is missing or expired (also an error whose details would show staff a record
        of a right they do not hold); 404: no such thing; 409: changed since it was loaded,
        nothing saved (`orillacart_stock_changed` lists the levels as they are now in `data.changed`,
        `orillacart_product_changed` has the product in `data.product`): show it and save again; 422: refused, as
        the message says; 429: too many tries, see `Retry-After`.

        Saves that would overwrite what others changed send what they loaded. Stock levels (`PATCH /stock-levels`,
        `PUT /stock/{kind}/{id}`): each cell is either `{"stockroom_id", "quantity", "was"}`, the level to set and the
        level loaded (`null` when the stockroom had none; a `quantity` of `null` removes the level), set only while
        the level is still `was`, or `{"stockroom_id", "change"}`, added to the level as it is (below zero to take,
        never below zero). A product's details (`PUT /products/{id}`): `updated_at` as `GET /products/{id}` gave it
        (`null` for one never saved); the assistant may leave it out, and its save then overwrites (the last save
        wins).

        MD;

    /** @param list<AddedRoute> $added the routes of plugins that use the shop's public API, OrillaCart Extensions' among them */
    public function __construct(private RouteCollection $routes, private array $added = []) {}

    /**
     * The routes of the plugin in the folder, without WordPress: for bin/rest-docs and the test.
     *
     * @param \Closure(Registry): void ...$addOns registers the routes of a plugin whose own are to be among them
     */
    public static function ofPlugin(string $pluginDir, \Closure ...$addOns): self
    {
        $builder = Kernel::buildContainer($pluginDir);
        $builder->register(self::ADD_ONS)->setSynthetic(true);
        $builder->getDefinition(WordPressExtensions::class)->setArgument('$besides', new Reference(self::ADD_ONS));
        $builder->getDefinition(RouteCollection::class)->setPublic(true);
        // What reads the site to register (the routes scripts declare) cannot here, and is not this document's.
        $builder->register(NullLogger::class);
        $builder->setAlias(LoggerInterface::class, NullLogger::class);
        $builder->compile();
        $builder->set(self::ADD_ONS, new \ArrayObject($addOns));
        $routes = $builder->get(RouteCollection::class);
        $extensions = $builder->get(WordPressExtensions::class);
        \assert($routes instanceof RouteCollection && $extensions instanceof WordPressExtensions);

        return new self($routes, $extensions->routes());
    }

    /**
     * @return list<array{method: string, path: string, access: string, nonce: bool, limit: ?string, summary: string, body: list<array{name: string, type: string, rules: string}>, query: list<array{name: string, type: string, rules: string}>}>
     */
    public function routes(): array
    {
        $documented = [];
        foreach ($this->routes->all() as $route) {
            [$body, $query] = RouteInputs::dtos($route->action);
            foreach ($route->methods as $method) {
                $documented[] = [
                    'method' => $method,
                    'path' => $route->path,
                    'access' => self::access($route, $method),
                    'nonce' => $route->needsNonce($method),
                    'limit' => self::limit($route->guard),
                    'summary' => RouteInputs::summary($route->action),
                    'body' => $route->isSafe($method) || $body === null ? [] : self::fields($body),
                    'query' => $route->isSafe($method) && $query !== null ? self::fields($query) : [],
                ];
            }
        }
        foreach ($this->added as $added) {
            $route = $added->definition;
            $method = $route->methods[0];
            $fields = self::fieldsOf($added);
            $documented[] = [
                'method' => $method,
                'path' => $route->path,
                'access' => self::access($route, $method),
                'nonce' => $route->needsNonce($method),
                'limit' => self::limit($route->guard),
                'summary' => self::saidOf($added),
                'body' => $method === 'GET' ? [] : $fields,
                'query' => $method === 'GET' ? $fields : [],
            ];
        }
        usort($documented, static fn(array $a, array $b): int => [$a['path'], self::order($a['method'])] <=> [$b['path'], self::order($b['method'])]);

        return $documented;
    }

    public function markdown(): string
    {
        $out = [self::INTRO];
        $area = null;
        foreach ($this->routes() as $route) {
            $parts = explode('/', trim($route['path'], '/'));
            $first = $parts[0] === 'addons' ? implode('/', \array_slice($parts, 0, 2)) : $parts[0];
            if ($first !== $area) {
                $area = $first;
                $out[] = "## /{$area}\n";
            }
            $out[] = "### `{$route['method']} {$route['path']}`\n";
            if ($route['summary'] !== '') {
                $out[] = $route['summary'] . "\n";
            }
            $out[] = '- Who: ' . $route['access'] . ($route['nonce'] ? '; needs a nonce (not with an API key)' : '') . ($route['limit'] !== null ? '; at most ' . $route['limit'] : '');
            foreach (['body' => 'Body (JSON)', 'query' => 'Query'] as $kind => $label) {
                if ($route[$kind] !== []) {
                    $out[] = "- {$label}:";
                    foreach ($route[$kind] as $field) {
                        $out[] = "  - `{$field['name']}` ({$field['type']})" . ($field['rules'] === '' ? '' : ': ' . $field['rules']);
                    }
                }
            }
            $out[] = '';
        }
        $shapes = $this->shapes();
        if ($shapes !== []) {
            $out[] = "## Shapes\n";
            $out[] = "The objects fields above take.\n";
            foreach ($shapes as $name => $fields) {
                $out[] = "### {$name}\n";
                foreach ($fields as $field) {
                    $out[] = "- `{$field['name']}` ({$field['type']})" . ($field['rules'] === '' ? '' : ': ' . $field['rules']);
                }
                $out[] = '';
            }
        }

        return rtrim(implode("\n", $out)) . "\n";
    }

    /** What a plugin says of its route: as the assistant's tool, else what its method's docblock begins with. */
    private static function saidOf(AddedRoute $added): string
    {
        if ($added->tool !== null) {
            return $added->tool->tool->description;
        }
        [$class, $method] = [...explode('::', rtrim($added->name, '()')), ''];

        return method_exists($class, $method) ? RouteInputs::said(new \ReflectionMethod($class, $method)) : '';
    }

    /**
     * What a plugin's route takes beside the parts of its path, as its tool's schema says it.
     *
     * @return list<array{name: string, type: string, rules: string}>
     */
    private static function fieldsOf(AddedRoute $added): array
    {
        $tool = $added->tool?->tool;
        $schema = $tool->inputSchema ?? [];
        $required = \is_array($schema['required'] ?? null) ? $schema['required'] : [];
        $fields = [];
        foreach (\is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $says) {
            if (!\is_array($says) || \in_array($name, $tool->placeholders ?? [], true)) {
                continue;
            }
            $rules = \in_array($name, $required, true) ? ['required'] : [];
            if (\is_string($says['description'] ?? null)) {
                $rules[] = $says['description'];
            } elseif (\is_string($says['pattern'] ?? null)) {
                $rules[] = 'matches `' . $says['pattern'] . '`';
            }
            if (\is_scalar($says['default'] ?? null) && $says['default'] !== '') {
                $rules[] = 'default ' . var_export($says['default'], true);
            }
            $types = \is_array($says['type'] ?? null) ? $says['type'] : [$says['type'] ?? 'mixed'];
            $fields[] = ['name' => (string) $name, 'type' => implode('|', array_filter($types, \is_string(...))), 'rules' => implode('; ', $rules)];
        }

        return $fields;
    }

    /**
     * The shop's objects the routes' fields take, and theirs, by short name.
     *
     * @return array<string, list<array{name: string, type: string, rules: string}>>
     */
    private function shapes(): array
    {
        $waiting = [];
        foreach ($this->routes->all() as $route) {
            foreach (RouteInputs::dtos($route->action) as $dto) {
                if ($dto !== null) {
                    array_push($waiting, ...RouteInputs::nested($dto));
                }
            }
        }
        $shapes = [];
        while ($waiting !== []) {
            $class = array_shift($waiting);
            $name = self::shortType($class);
            if (isset($shapes[$name])) {
                continue;
            }
            $shapes[$name] = self::fields($class);
            array_push($waiting, ...RouteInputs::nested($class));
        }
        ksort($shapes);

        return $shapes;
    }

    /** Who holds each of the shop's rights (design 78), as the reference says it. */
    private const array RIGHTS = [
        Capability::MANAGE_SHOP => 'full shop managers only',
        Capability::STAFF => 'any of the shop\'s staff',
        Capability::ORDERS => 'staff who may change orders (`orillacart_orders`)',
        Capability::VIEW_ORDERS => 'staff who may see orders (`orillacart_view_orders`)',
        Capability::REFUNDS => 'staff who may give money back (`orillacart_refunds`)',
        Capability::CUSTOMERS => 'staff who may change customers (`orillacart_customers`)',
        Capability::VIEW_CUSTOMERS => 'staff who may see customers (`orillacart_view_customers`)',
        Capability::CATALOG => 'staff who may change the catalog (`orillacart_catalog`)',
        Capability::VIEW_CATALOG => 'staff who may see the catalog (`orillacart_view_catalog`)',
        Capability::MARKETING => 'staff who may change coupons, discounts and gift cards (`orillacart_marketing`)',
        Capability::VIEW_MARKETING => 'staff who may see coupons, discounts and gift cards (`orillacart_view_marketing`)',
        Capability::VIEW_REPORTS => 'staff who may see the reports (`orillacart_view_reports`)',
        Capability::SETTINGS => 'staff who may change the settings (`orillacart_settings`)',
        Capability::VIEW_SETTINGS => 'staff who may see the settings (`orillacart_view_settings`)',
        Capability::EXTENSIONS => 'staff who may change extensions, keys and webhooks (`orillacart_extensions`)',
        Capability::VIEW_EXTENSIONS => 'staff who may see extensions, keys and webhooks (`orillacart_view_extensions`)',
    ];

    private static function order(string $method): int
    {
        return (int) array_search($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    private static function access(RouteDefinition $route, string $method): string
    {
        $capability = $route->capabilityFor($method);

        return match (true) {
            $route->signed => 'the payment provider, signed',
            $capability === Route::PUBLIC => 'anyone',
            $capability === Capability::ACCOUNT => 'logged-in customers',
            default => self::RIGHTS[$capability] ?? "users who can {$capability}",
        };
    }

    private static function limit(?string $guard): ?string
    {
        $limit = $guard === null ? null : TransientRateLimiter::limits()[$guard] ?? null;
        if ($limit === null) {
            return null;
        }
        [$count, $seconds] = $limit;

        return \sprintf(match ($seconds) {
            3600 => '%d an hour',
            600 => '%d every ten minutes',
            86400 => '%d a day',
            default => "%d every {$seconds} seconds",
        }, $count) . ' from each address';
    }

    /**
     * @param class-string $dto
     *
     * @return list<array{name: string, type: string, rules: string}>
     */
    private static function fields(string $dto): array
    {
        $fields = [];
        foreach (RouteInputs::fields($dto) as $field) {
            $rules = array_values(array_filter(array_map(RuleWords::of(...), $field->rules), static fn(string $rule): bool => $rule !== ''));
            if (!$field->required) {
                $default = $field->default;
                if ($default !== null && $default !== [] && $default !== '' && \is_scalar($default)) {
                    $rules[] = 'default ' . var_export($default, true);
                }
            } else {
                array_unshift($rules, 'required');
            }
            $fields[] = [
                'name' => $field->name,
                'type' => self::shortType($field->type),
                'rules' => implode('; ', $rules),
            ];
        }

        return $fields;
    }

    /** "?OrillaCart\Geography\Application\Dto\AddressData" reads "AddressData|null". */
    private static function shortType(string $type): string
    {
        $nullable = str_starts_with($type, '?');
        $short = (string) preg_replace('/(?:\w+\\\\)+(\w+)/', '$1', ltrim($type, '?'));

        return $nullable ? $short . '|null' : $short;
    }
}
