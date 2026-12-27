<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use Nyholm\Psr7\ServerRequest;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\WordPress\Extensions\AddOnRoutes;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Http\HttpKernel;
use OrillaCart\Shared\Http\Middleware\AuthorizationMiddleware;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Middleware\ErrorMiddleware;
use OrillaCart\Shared\Http\Routing\RouteCollection;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\CsrfProtection;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Http\FakeCsrfProtection;
use OrillaCartExtensions\Tests\Fixtures\OwnServices;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Phase 1 gate: every route the plugin declares passes the capability and nonce middleware.
 * Runs against the real container, so a route added later is covered without touching this test.
 */
final class RouteSecurityGateTest extends TestCase
{
    /**
     * Routes a payment provider calls server to server, without a nonce: their action checks the provider's
     * signature with the provider. A new one has to be added here, on purpose.
     */
    private const array SIGNED = [
        // OAuth for AI assistants' apps: anyone may register a client, which still needs the owner's yes, and each
        // address may register 20 an hour; public clients prove themselves with PKCE at the token endpoint.
        'POST /oauth/register',
        'POST /oauth/token',
        // A payment provider's page posting the customer back: it changes nothing, and sends them on to the address
        // whose signature is checked as they open it.
        'POST /payments/{gateway}/cancel',
        'POST /payments/{gateway}/return',
        'POST /payments/{gateway}/webhook',
        // Shoppers' agents (UCP, design 75), server to server: they act for no one (a session is its own cart,
        // never the caller's cookies' or account's), every change names an idempotency key and is counted.
        'POST /ucp/carts',
        'PUT /ucp/carts/{id}',
        'POST /ucp/carts/{id}/cancel',
        'POST /ucp/catalog/lookup',
        'POST /ucp/catalog/search',
        'POST /ucp/checkout-sessions',
        'PUT /ucp/checkout-sessions/{id}',
        'POST /ucp/checkout-sessions/{id}/cancel',
        'POST /ucp/checkout-sessions/{id}/complete',
        'POST /ucp/mcp',
        'POST /ucp/oauth/revoke',
        'POST /ucp/oauth/token',
    ];

    /**
     * Routes anyone may call, logged in or not: the storefront's and the payment provider's. A new one has to be
     * added here, on purpose, after checking what it reveals or changes for a visitor.
     */
    private const array PUBLIC = [
        // Shoppers' agents (UCP, design 75): what shoppers find, and checkout sessions of their own carts, each by
        // an id only its agent was given; nothing of a customer's, nothing while the owner has not switched it on.
        'GET /ucp/checkout-sessions/{id}',
        'GET /ucp/carts/{id}',
        'GET /ucp/oauth/.well-known/oauth-authorization-server',
        'GET /ucp/oauth/.well-known/openid-configuration',
        'GET /ucp/orders/{id}',
        'POST /ucp/carts',
        'POST /ucp/carts/{id}/cancel',
        'POST /ucp/catalog/lookup',
        'POST /ucp/catalog/search',
        'POST /ucp/checkout-sessions',
        'PUT /ucp/carts/{id}',
        'PUT /ucp/checkout-sessions/{id}',
        'POST /ucp/checkout-sessions/{id}/cancel',
        'POST /ucp/checkout-sessions/{id}/complete',
        'POST /ucp/mcp',
        'POST /ucp/oauth/revoke',
        'POST /ucp/oauth/token',
        'GET /cart',
        // The caller's own cart's distance from free shipping, by its cookie: nothing of anyone else's.
        'GET /cart/free-shipping',
        // The promotions the caller's own cart gets or could get, and only the codes the shop chose to show.
        'GET /cart/promotions',
        'POST /cart/items',
        'PUT /cart/items/{id}',
        'DELETE /cart/items/{id}',
        // Gives the caller's own cart back the free items it removed: what its discounts give, nothing more.
        'POST /cart/given/{code}',
        'POST /cart/coupons',
        'DELETE /cart/coupons/{code}',
        'POST /cart/gift-cards',
        'DELETE /cart/gift-cards/{code}',
        'PUT /cart/store-credit',
        // Only the browser's own cart: the email given at checkout, and whether to be reminded of the cart.
        'POST /cart/checkout-contact',
        'POST /checkout',
        'POST /checkout/email-confirmation',
        'POST /checkout/summary',
        // What add-ons' address checks say of the addresses typed; changes nothing, and is rate limited.
        'POST /checkout/addresses',
        'GET /receipts/{receipt}',
        // Paying an unpaid order later: only with its secret key, and only a method the shop offers for it.
        'POST /receipts/{receipt}/payment',
        'POST /receipts/link',
        'POST /receipts/lookup',
        'POST /receipts/{receipt}/reorder',
        // Asking to return items: only with the receipt's secret key, for items of that order that can go back.
        'POST /receipts/{receipt}/returns',
        // The EU's withdrawal function, without logging in, as the law asks: a declaration is answered the same
        // whether or not an order has its number and email. Only the order's customer, or the link mailed to its
        // address, sees the order's items.
        'POST /withdrawals/declarations',
        'POST /withdrawals/answers',
        'POST /withdrawals/orders',
        'POST /withdrawals',
        'POST /accounts',
        'POST /accounts/confirm',
        // A mistake in an extension's script, from a visitor's browser: a few words among the extension's runs, a few an hour.
        'POST /addons/extensions/{id}/frame-errors',
        'POST /back-in-stock',
        // Published reviews anyone may read; writing one is as the shop's policy and the site's discussion settings allow.
        'GET /products/{id}/reviews',
        // The cards of published products, as any list of the shop shows them.
        'GET /product-cards',
        'POST /products/{id}/reviews',
        'GET /session',
        'GET /payments/{gateway}/return',
        'GET /payments/{gateway}/cancel',
        // A provider's page that posts the customer back: only sent on to the two above.
        'POST /payments/{gateway}/return',
        'POST /payments/{gateway}/cancel',
        // Where the MCP endpoint's OAuth server is, and what it offers: addresses, nothing of the shop's.
        'GET /oauth/protected-resource',
        'GET /oauth/.well-known/oauth-authorization-server',
        'GET /oauth/.well-known/openid-configuration',
        'POST /oauth/register',
        'POST /oauth/token',
        'POST /payments/{gateway}/webhook',
        'GET /countries',
        'GET /countries/{code}/states',
        // A published bundle's price and stock with the visitor's choices, as its page shows them.
        'POST /products/{id}/bundle-quote',
        // A file for a published product's file field: checked, written again and kept privately, rate limited; it
        // gives back only a token to answer with, and no route serves the file to visitors.
        'POST /form-uploads',
    ];

    private static ContainerBuilder $container;
    private static FakeAuthorization $authorization;
    private static FakeCsrfProtection $csrf;

    public static function setUpBeforeClass(): void
    {
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->register('test.add_ons')->setSynthetic(true);
        $builder->getDefinition(WordPressExtensions::class)->setArgument('$besides', new Reference('test.add_ons'));
        foreach ([HttpKernel::class, RouteCollection::class] as $id) {
            $builder->getDefinition($id)->setPublic(true);
        }
        // The WordPress implementations are swapped for fakes the test controls.
        $builder->register('test.authorization', FakeAuthorization::class)->setSynthetic(true);
        $builder->register('test.csrf', FakeCsrfProtection::class)->setSynthetic(true);
        $builder->setAlias(Authorization::class, 'test.authorization');
        $builder->setAlias(CsrfProtection::class, 'test.csrf');
        // What reads the site to register (the routes scripts declare) cannot here, and says so in the log.
        $builder->register(NullLogger::class);
        $builder->setAlias(LoggerInterface::class, NullLogger::class);
        $builder->compile();
        $builder->set('test.add_ons', new \ArrayObject([OwnServices::routes(...)]));

        // Services built once hold these instances; tests change their state, never replace them.
        self::$authorization = new FakeAuthorization();
        self::$csrf = new FakeCsrfProtection();
        $builder->set('test.authorization', self::$authorization);
        $builder->set('test.csrf', self::$csrf);
        self::$container = $builder;
    }

    public function testThePluginDeclaresRoutes(): void
    {
        self::assertNotEmpty($this->routes());
    }

    public function testEveryRouteRunsTheSecurityMiddleware(): void
    {
        $kernel = self::$container->get(HttpKernel::class);
        self::assertInstanceOf(HttpKernel::class, $kernel);

        self::assertSame(
            [ErrorMiddleware::class, AuthorizationMiddleware::class, CsrfMiddleware::class],
            \array_slice($kernel->middleware(), 0, 3),
        );
    }

    public function testEveryProtectedRouteRefusesVisitorsAndUsersWithoutTheCapability(): void
    {
        foreach ($this->routes() as $route) {
            if ($route->isPublic()) {
                continue;
            }
            foreach ($route->methods as $method) {
                $this->actAs(loggedIn: false, capabilities: [], nonces: [], csrfRequired: false);
                self::assertSame(401, $this->statusOf($route, $method), $method . ' ' . $route->path . ' served a visitor');

                $this->actAs(loggedIn: true, capabilities: [], nonces: [], csrfRequired: false);
                self::assertSame(403, $this->statusOf($route, $method), $method . ' ' . $route->path . ' served a user without ' . $route->capability);
            }
        }
    }

    public function testEveryUnsafeRouteRefusesMissingAndForgedNonces(): void
    {
        foreach ($this->routes() as $route) {
            foreach ($route->methods as $method) {
                if ($route->isSafe($method)) {
                    continue;
                }
                if (!$route->needsNonce($method)) {
                    self::assertContains("{$method} {$route->path}", self::SIGNED, "{$method} {$route->path} skips the nonce without being a known signed route");
                    continue;
                }
                $this->actAs(loggedIn: true, capabilities: [$route->capability], nonces: [$route->nonce => 'good-token'], csrfRequired: true);

                self::assertSame(403, $this->statusOf($route, $method), $method . ' ' . $route->path . ' ran without a nonce');
                self::assertSame(403, $this->statusOf($route, $method, 'forged'), $method . ' ' . $route->path . ' ran with a forged nonce');
            }
        }
    }

    public function testTheKnownSignedRoutesAreStillSigned(): void
    {
        $signed = [];
        foreach ($this->routes() as $route) {
            foreach ($route->methods as $method) {
                if (!$route->isSafe($method) && !$route->needsNonce($method)) {
                    $signed[] = "{$method} {$route->path}";
                }
            }
        }

        self::assertSame(self::SIGNED, $signed);
    }

    /**
     * A public write is rate-limited: by the guard its route names, or, for these, by the action itself (the
     * agents' and OAuth's own limits; a payment provider's notification is checked by its signature).
     */
    private const array LIMITED_BY_THE_ACTION = [
        'POST /oauth/register',
        'POST /oauth/token',
        'POST /payments/{gateway}/cancel',
        'POST /payments/{gateway}/return',
        'POST /payments/{gateway}/webhook',
        'POST /ucp/carts',
        'POST /ucp/carts/{id}/cancel',
        'POST /ucp/catalog/lookup',
        'POST /ucp/catalog/search',
        'POST /ucp/checkout-sessions',
        'POST /ucp/checkout-sessions/{id}/cancel',
        'POST /ucp/checkout-sessions/{id}/complete',
        'POST /ucp/mcp',
        'POST /ucp/oauth/revoke',
        'POST /ucp/oauth/token',
        'PUT /ucp/carts/{id}',
        'PUT /ucp/checkout-sessions/{id}',
    ];

    public function testEveryPublicWriteIsRateLimited(): void
    {
        $unguarded = [];
        foreach ($this->routes() as $route) {
            foreach ($route->methods as $method) {
                if ($route->isPublic() && !$route->isSafe($method) && $route->guard === null) {
                    $unguarded[] = "{$method} {$route->path}";
                }
            }
        }
        sort($unguarded);

        self::assertSame(self::LIMITED_BY_THE_ACTION, $unguarded, 'A public write names a guard: #[Route(…, guard: …)].');
    }

    /**
     * PLAN 1154: the list above was trusted, and the agents' catalog search, a POST, was limited by nothing. Each
     * route on it has an action that counts every call: a rate limiter hit, not only on a change. A payment
     * provider's notification is the one checked by the provider's signature instead, which no caller can make.
     */
    public function testTheActionsThatLimitThemselvesDoSoOnEveryCall(): void
    {
        $unlimited = [];
        foreach ($this->routes() as $route) {
            foreach ($route->methods as $method) {
                $name = "{$method} {$route->path}";
                if (!\in_array($name, self::LIMITED_BY_THE_ACTION, true) || $name === 'POST /payments/{gateway}/webhook') {
                    continue;
                }
                $file = class_exists($route->action) ? new \ReflectionClass($route->action)->getFileName() : false;
                $source = $file === false ? '' : (string) file_get_contents($file);
                $hits = preg_match_all('/[^;{}]*->hit\(/', $source, $statements);
                $conditional = array_filter($statements[0], static fn(string $statement): bool => preg_match('/\$changes\b|CHANGES/', $statement) === 1);
                if ($hits === 0 || $conditional !== []) {
                    $unlimited[] = $name;
                }
            }
        }

        self::assertSame([], $unlimited, 'an action that limits its public route itself counts every call to it, not only its changes');
    }

    public function testThePublicRoutesAreTheKnownOnes(): void
    {
        $public = [];
        foreach ($this->routes() as $route) {
            if ($route->isPublic()) {
                foreach ($route->methods as $method) {
                    $public[] = "{$method} {$route->path}";
                }
            }
        }
        $known = self::PUBLIC;
        sort($public);
        sort($known);

        self::assertSame($known, $public);
    }

    /** @return list<RouteDefinition> */
    private function routes(): array
    {
        $routes = self::$container->get(RouteCollection::class);
        self::assertInstanceOf(RouteCollection::class, $routes);

        $extensions = self::$container->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $extensions);
        $added = new AddOnRoutes($extensions)->routes();
        self::assertNotEmpty($added, 'OrillaCart Extensions\' routes, which go through the public API');

        return [...$routes->all(), ...$added];
    }

    /**
     * @param list<string>          $capabilities
     * @param array<string, string> $nonces
     */
    private function actAs(bool $loggedIn, array $capabilities, array $nonces, bool $csrfRequired): void
    {
        self::$authorization->loggedIn = $loggedIn;
        self::$authorization->capabilities = $capabilities;
        self::$csrf->validTokens = $nonces;
        self::$csrf->required = $csrfRequired;
    }

    private function statusOf(RouteDefinition $route, string $method, ?string $nonce = null): int
    {
        $kernel = self::$container->get(HttpKernel::class);
        self::assertInstanceOf(HttpKernel::class, $kernel);

        $path = (string) preg_replace('/\{[^}]+\}/', '1', $route->path);
        $request = new ServerRequest($method, '/wp-json/' . RouteCollection::REST_NAMESPACE . $path, $nonce === null ? [] : ['X-WP-Nonce' => $nonce])
            ->withAttribute(RouteDefinition::ATTRIBUTE, $route);

        return $kernel->handle($request)->getStatusCode();
    }
}
