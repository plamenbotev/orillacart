<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Http;

use OrillaCart\Packages\Application\Dto\ScriptResponse;
use OrillaCart\Packages\Application\RouteAnswers;
use OrillaCart\Packages\Application\ScriptedRouteHandler;
use OrillaCart\Packages\Application\ScriptedRoutes;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Output\RedirectResponder;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\View\TemplateRenderer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The one action behind every scripted route: the request as a map to the handler, what `respond` made as the
 * response. Not a #[Route]: ScriptedRoutes declares the routes at run time and names this action for each. A
 * visitor's GET of a route that declares `cache` is answered from what an earlier one got (design 74).
 */
final readonly class ScriptedRouteAction implements RequestHandlerInterface
{
    /** Whether a visitor's answer came from the route's cache (hit) or was kept for the next (miss). */
    public const string CACHE_HEADER = 'X-OrillaCart-Cache';
    /** The request headers a script may read. */
    /**
     * The headers a script reads: what a browser or an app says of itself, and what providers sign their webhooks
     * with (Stripe; Standard Webhooks, as Svix sends them; GitHub; Shopify; PayPal's), for webhook.verify. Never
     * the cookies or the authorization, which are the caller's sign-in to the shop.
     */
    private const array HEADERS = [
        'accept', 'accept-language', 'content-type', 'user-agent', 'x-request-id',
        'stripe-signature', 'webhook-id', 'webhook-timestamp', 'webhook-signature', 'svix-id', 'svix-timestamp', 'svix-signature',
        'x-hub-signature-256', 'x-shopify-hmac-sha256', 'x-signature', 'x-webhook-signature',
        'paypal-transmission-id', 'paypal-transmission-time', 'paypal-transmission-sig', 'paypal-cert-url', 'paypal-auth-algo',
    ];

    public function __construct(
        private ScriptedRouteHandler $handler,
        private Authorization $authorization,
        private JsonResponder $json,
        private RedirectResponder $redirect,
        private TemplateRenderer $templates,
        private ?RouteAnswers $answers = null,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $route = RouteDefinition::fromRequest($request);
        $method = $request->getMethod();
        $map = $this->requestMap($request, $route);
        // The route and its parameters as the handler gets them: the address the request came by need not be one.
        $path = $route->path . '|' . serialize($map['params']);
        $query = $request->getQueryParams();
        // A visitor's answer the route keeps (`cache: seconds`): a signed-in caller's may be theirs alone.
        $cached = $this->authorization->userId() === null ? $this->handler->cached($method, $route->path) : null;
        if ($cached !== null && $this->answers !== null) {
            $known = $this->answers->get($cached[1], $path, $query);
            if ($known !== null) {
                return $this->json->exact($known['body'], $known['status'])->withHeader(self::CACHE_HEADER, 'hit');
            }
        }
        if ($cached !== null) {
            // The answer is kept for every visitor who asks the same: it is made from what it is kept by (the
            // parameters, the query, the language and the currency), not from what one visitor's browser sent.
            $map = ['headers' => [], 'body' => null, 'raw' => ''] + $map;
        }
        $answer = $this->handler->handle($method, $route->path, $map, $this->caller($request));

        $body = match ($answer->kind) {
            ScriptResponse::JSON => $answer->data,
            // REST answers JSON: a rendered template travels in it, for the caller to put where it wants.
            ScriptResponse::HTML => ['html' => $this->templates->render((string) $answer->template, $answer->data ?? [])],
            default => null,
        };
        if ($body === null && $answer->kind === ScriptResponse::REDIRECT && $this->authorization->userId() !== null) {
            // A signed-in caller is a script with the caller's sign-in (WordPress takes a followed link as a
            // visitor's): it follows a redirect with the nonce, and a route of the site's REST API sent to would
            // answer as that user (PLAN 958). A redirect is for a visitor's browser.
            return $this->json->error(409, 'orillacart_extension_refused', 'A route sends a visitor on, not a signed-in caller: answer this caller with JSON (respond.json).');
        }
        if ($body === null) {
            return $answer->kind === ScriptResponse::REDIRECT
                ? $this->redirect->to((string) $answer->url, $answer->status)
                : $this->json->error($answer->status, $answer->status >= 500 ? 'orillacart_extension_failed' : 'orillacart_extension_refused', $answer->message);
        }
        // Written as the script made it: a map inside the answer stays a map ({} and {"0": …}), not a list.
        $response = $this->json->exact($body, $answer->status);
        if ($cached === null || $this->answers === null) {
            return $response;
        }
        // Only what went well is kept: a refusal or a failure is asked again.
        if ($answer->status === 200) {
            $this->answers->set($cached[1], $path, $query, ['status' => 200, 'body' => $body], $cached[0]);
        }

        return $response->withHeader(self::CACHE_HEADER, 'miss');
    }

    /** Who sent it: a signed-in caller by account, a visitor by address (an IPv6 /64), as one office's staff are not one caller. */
    private function caller(ServerRequestInterface $request): string
    {
        $userId = $this->authorization->userId();

        return $userId !== null ? 'user:' . $userId : CallerKeys::network('ip:' . ClientAddress::of($request->getServerParams()));
    }

    /** @return array<string, mixed> */
    private function requestMap(ServerRequestInterface $request, RouteDefinition $route): array
    {
        $params = [];
        preg_match_all('/\{([A-Za-z_][A-Za-z0-9_]*)\}/', $route->path, $names);
        foreach ($names[1] as $name) {
            $value = $request->getAttribute($name);
            $params[$name] = \is_scalar($value) ? rawurldecode((string) $value) : null;
        }
        $headers = [];
        foreach (self::HEADERS as $name) {
            if ($request->hasHeader($name)) {
                $headers[$name] = $request->getHeaderLine($name);
            }
        }
        $raw = (string) $request->getBody();
        $body = $request->getParsedBody();
        if ($body === null || $body === []) {
            $decoded = $raw === '' ? null : json_decode($raw, true);
            $body = \is_array($decoded) ? $decoded : ($raw === '' ? null : $raw);
        }
        $userId = $this->authorization->userId();

        return [
            'method' => $request->getMethod(),
            'path' => substr($route->path, \strlen(ScriptedRoutes::PREFIX)),
            'params' => $params,
            'query' => $request->getQueryParams(),
            'body' => $body,
            // The body as sent, byte for byte: what a webhook's signature is of.
            'raw' => $raw,
            'headers' => $headers,
            'user' => ['id' => $userId, 'logged_in' => $userId !== null, 'manager' => $this->authorization->isGranted(Capability::MANAGE_SHOP)],
        ];
    }
}
