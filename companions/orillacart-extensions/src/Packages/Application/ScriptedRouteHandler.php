<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Limit\Limits;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Application\RequestHeaders;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Refusal;

/**
 * Answers a scripted route: finds the extension and declaration a method and path are for, runs the handler with
 * the request as a map, and gives back what `respond` made, every failure as an error response. A public route
 * that changes something is counted for its caller first (design 74): reads and signed-in callers are not, as the
 * shop's own are not; a flood is the site's firewall's to stop. What is counted is what a firewall cannot tell
 * from use: codes tried one after another, the extension's hourly email and HTTP allowance spent by one visitor.
 */
final readonly class ScriptedRouteHandler
{
    /**
     * What a visitor or a customer hears of a run that ended as unavailable. Its own words name the server that did not
     * answer, at times with its address: they are in the run's log, for the manager. A script that has something to
     * tell them answers it (`respond.error(503, …)`).
     */
    private const string LATER = 'This is not available right now. Try again in a moment.';

    public function __construct(private ScriptedRoutes $routes, private ScriptRunner $runner, private ?Limits $limits = null) {}

    /**
     * @param array<string, mixed> $request as the script sees it
     * @param string|null          $caller  who sent it over HTTP (Limits::visitor()); null for the
     *                                      assistant's tools, which are no request to the route
     *
     * @throws Refusal 429 for a caller over the route's limit
     */
    public function handle(string $method, string $path, array $request, ?string $caller = null, bool $onlyReads = false): ScriptResponse
    {
        $found = $this->routes->handler($method, $path);
        if ($found === null) {
            return new ScriptResponse(ScriptResponse::ERROR, 404, message: 'No extension answers here.');
        }
        [$loaded, $declaration] = $found;
        $spending = null;
        if ($caller !== null && ScriptedRoutes::who($declaration) === 'public') {
            $count = fn() => $this->count($loaded->slug, $method . ' ' . $path, ScriptedRoutes::limitOf($declaration), $caller);
            if ($method !== 'GET') {
                $count();
            } else {
                // A read is not counted, unless it spends: an anonymous visitor's GETs that call out, mail, push jobs
                // or write count as writes do, so no one visitor spends the extension's hourly allowance.
                $spending = static function () use ($count): void {
                    try {
                        $count();
                    } catch (Refusal $e) {
                        throw new LimitReached('That was a lot at once. Wait a little, then try again.', ['retry_after' => \is_int($e->details['retry_after'] ?? null) ? $e->details['retry_after'] : 60, 'too_many' => true]);
                    }
                };
            }
        }
        try {
            // A map or a value: JSON, as the common case needs no respond.json().
            return $this->runner->run($loaded, (string) $declaration['handler'], [$request], static fn(mixed $answer): ScriptResponse => $answer instanceof ScriptResponse ? $answer : ScriptResponse::json(Ops::plain($answer)), new RunTerms($spending, $onlyReads));
        } catch (HandlerFailed $e) {
            if (\is_array($e->data) && ($e->data['too_many'] ?? false) === true) {
                throw self::tooMany($e->data['retry_after'] ?? 60);
            }
            return match ($e->kind) {
                HandlerFailed::REFUSED => new ScriptResponse(ScriptResponse::ERROR, 400, message: $e->getMessage()),
                HandlerFailed::UNAVAILABLE => new ScriptResponse(ScriptResponse::ERROR, 503, message: $caller === null || ScriptedRoutes::who($declaration) === 'manager' ? $e->getMessage() : self::LATER),
                default => new ScriptResponse(ScriptResponse::ERROR, 500, message: 'The extension failed; the shop logged it.'),
            };
        }
    }

    /**
     * The headers the route names besides those every script reads.
     *
     * @return list<string>
     */
    public function headers(string $method, string $path): array
    {
        $found = $this->routes->handler($method, $path);

        return $found === null ? [] : RequestHeaders::named($found[1]);
    }

    /**
     * How long a visitor's answer from the route is kept, and what it depends on besides the request: the
     * extension, its build and its settings. Null for a route that keeps none (not public, not GET, or no `cache`).
     *
     * @return array{int, string, string}|null seconds, the extension, and its build and settings
     */
    public function cached(string $method, string $path): ?array
    {
        $found = $method === 'GET' ? $this->routes->handler($method, $path) : null;
        if ($found === null || ScriptedRoutes::who($found[1]) !== 'public') {
            return null;
        }
        [$loaded, $declaration] = $found;
        $seconds = ScriptedRoutes::cacheOf($declaration);

        return $seconds === 0 ? null : [$seconds, $loaded->slug, hash('sha256', Scripts::checksum($loaded->package->runningSource()) . '|' . serialize($loaded->package->settings()))];
    }

    /**
     * The route's own limit counts it alone (a site's filter of extension_route overrides every route's); the shop's (extension_public) counts all of
     * the extension's public writes together, so a busy one leaves the others theirs.
     *
     * @param int|false|null $limit as the route declares it
     */
    private function count(string $extension, string $route, int|false|null $limit, string $caller): void
    {
        if ($limit === false || $this->limits === null) {
            return;
        }
        $wait = $limit === null
            ? $this->limits->hit(ScriptedRoutes::GUARD_PUBLIC, 'ext:' . $extension . '|' . $caller)
            : $this->limits->hit(ScriptedRoutes::GUARD_ROUTE, 'route:' . md5($extension . ' ' . $route) . '|' . $caller, $limit);
        if ($wait !== null) {
            throw self::tooMany($wait);
        }
    }

    /** @param mixed $wait seconds until the caller may again */
    private static function tooMany(mixed $wait): Refusal
    {
        return new Refusal('That was a lot at once. Wait a little, then try again.', 'orillacart_too_many_requests', status: 429, details: ['retry_after' => $wait]);
    }
}
