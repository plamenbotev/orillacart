<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Application\PackageRefusals;
use OrillaCartExtensions\Packages\Application\RouteAnswers;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;

/**
 * What a scripted route answers: the request as a map to the handler, what `respond` made as the answer. A visitor's
 * GET of a route that declares `cache` is answered from what an earlier one got (design 74).
 */
final readonly class ScriptedRouteAnswers
{
    /** Whether a visitor's answer came from the route's cache (hit) or was kept for the next (miss). */
    public const string CACHE_HEADER = 'X-Addon-Cache';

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
        private Limits $limits,
        private CallerRights $rights,
        private PackageRefusals $refusals,
        private ?RouteAnswers $answers = null,
    ) {}

    /**
     * @param string $path the route's, as declared: /x/<extension>/hello/{name}
     *
     * @throws Refused
     */
    public function answer(Request $request, string $path): Answer
    {
        $map = $this->requestMap($request, $path);
        // The route and its parameters as the handler gets them: the address the request came by need not be one.
        $asked = $path . '|' . serialize($request->params);
        // A visitor's answer the route keeps (`cache: seconds`): a signed-in caller's may be theirs alone.
        $cached = $request->userId === null && $this->answers !== null ? $this->handler->cached($request->method, $path) : null;
        if ($cached === null) {
            return $this->sent($this->handled($request->method, $path, $map), $request->userId !== null);
        }
        $known = $this->answers?->get($cached[1], $asked, $request->query);
        if ($known !== null) {
            return Answer::json($known['body'], $known['status'])->withHeader(self::CACHE_HEADER, 'hit');
        }
        // The answer is kept for every visitor who asks the same: it is made from what it is kept by (the
        // parameters, the query, the language and the currency), not from what one visitor's browser sent.
        $made = $this->handled($request->method, $path, ['headers' => [], 'body' => null, 'raw' => ''] + $map);
        $answer = $this->sent($made, false);
        $body = self::body($made);
        if ($body === null) {
            return $answer;
        }
        // Only what went well is kept: a refusal or a failure is asked again.
        if ($made->status === 200) {
            $this->answers?->set($cached[1], $asked, $request->query, ['status' => 200, 'body' => $body], $cached[0]);
        }

        return $answer->withHeader(self::CACHE_HEADER, 'miss');
    }

    /**
     * @param array<string, mixed> $map the request, as the handler takes it
     *
     * @throws Refused
     */
    private function handled(string $method, string $path, array $map): ScriptResponse
    {
        return $this->refusals->around(fn(): ScriptResponse => $this->handler->handle($method, $path, $map, $this->limits->visitor()));
    }

    /** @throws Refused */
    private function sent(ScriptResponse $made, bool $loggedIn): Answer
    {
        $body = self::body($made);
        if ($body !== null) {
            return Answer::json($body, $made->status);
        }
        if ($made->kind !== ScriptResponse::REDIRECT) {
            return $made->status < 500
                ? throw new Refused($made->message, $made->status, 'orillacart_extension_refused')
                : Answer::json(['code' => 'orillacart_extension_failed', 'message' => $made->message, 'data' => ['status' => $made->status]], $made->status);
        }
        if ($loggedIn) {
            // A signed-in caller is a script with the caller's sign-in (WordPress takes a followed link as a
            // visitor's): it follows a redirect with the nonce, and a route of the site's REST API sent to would
            // answer as that user (PLAN 958). A redirect is for a visitor's browser.
            throw new Refused('A route sends a visitor on, not a signed-in caller: answer this caller with JSON (respond.json).', 409, 'orillacart_extension_refused');
        }
        // Its host is the site's or one the extension declared: respond.redirect lets no other through.
        $host = parse_url((string) $made->url, \PHP_URL_HOST);

        return Answer::redirect((string) $made->url, $made->status, \is_string($host) ? [$host] : []);
    }

    /**
     * Written as the script made it: a map inside the answer stays a map ({} and {"0": …}), not a list.
     *
     * @return array<string, mixed>|null
     */
    private static function body(ScriptResponse $made): ?array
    {
        return match ($made->kind) {
            ScriptResponse::JSON => $made->data,
            // REST answers JSON: a rendered template travels in it, for the caller to put where it wants.
            ScriptResponse::HTML => ['html' => (string) $made->html],
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function requestMap(Request $request, string $path): array
    {
        $body = $request->body;
        if ($body === []) {
            $decoded = $request->raw === '' ? null : json_decode($request->raw, true);
            $body = \is_array($decoded) ? $decoded : ($request->raw === '' ? null : $request->raw);
        }

        return [
            'method' => $request->method,
            'path' => substr($path, \strlen(ScriptedRoutes::PREFIX)),
            'params' => $request->params,
            'query' => $request->query,
            'body' => $body,
            // The body as sent, byte for byte: what a webhook's signature is of.
            'raw' => $request->raw,
            'headers' => array_intersect_key($request->headers, array_flip(self::HEADERS)),
            'user' => ScriptedRoutes::user($request->userId, $this->rights->holds(...)),
        ];
    }
}
