<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\Dto\UcpRequest;
use OrillaCart\Agents\Application\Ucp;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * UCP's REST binding (design 75): the catalogue's search and lookup, checkout sessions, and their orders. Agents call it server
 * to server, as payment providers call their webhooks, so it carries no nonce (signed: the action checks what
 * it needs), and it acts for no one: a session is its own cart, never the caller's cookies' or account's. Every
 * change names an Idempotency-Key. Every request is counted per caller before anything is read or kept for it, reads
 * by GET under a larger limit of their own.
 */
#[Route('/ucp/catalog/search', methods: ['POST'], capability: Route::PUBLIC, signed: true, changes: false)]
#[Route('/ucp/catalog/lookup', methods: ['POST'], capability: Route::PUBLIC, signed: true, changes: false)]
#[Route('/ucp/checkout-sessions', methods: ['POST'], capability: Route::PUBLIC, signed: true, changes: false)]
#[Route('/ucp/checkout-sessions/{id}', methods: ['GET', 'PUT'], capability: Route::PUBLIC, requirements: ['id' => 'chk_[a-f0-9]{32}'], signed: true, changes: false)]
#[Route('/ucp/checkout-sessions/{id}/complete', methods: ['POST'], capability: Route::PUBLIC, requirements: ['id' => 'chk_[a-f0-9]{32}'], signed: true, changes: false)]
#[Route('/ucp/checkout-sessions/{id}/cancel', methods: ['POST'], capability: Route::PUBLIC, requirements: ['id' => 'chk_[a-f0-9]{32}'], signed: true, changes: false)]
#[Route('/ucp/carts', methods: ['POST'], capability: Route::PUBLIC, signed: true, changes: false)]
#[Route('/ucp/carts/{id}', methods: ['GET', 'PUT'], capability: Route::PUBLIC, requirements: ['id' => 'cart_[a-f0-9]{32}'], signed: true, changes: false)]
#[Route('/ucp/carts/{id}/cancel', methods: ['POST'], capability: Route::PUBLIC, requirements: ['id' => 'cart_[a-f0-9]{32}'], signed: true, changes: false)]
#[Route('/ucp/orders/{id}', methods: ['GET'], capability: Route::PUBLIC, requirements: ['id' => '[1-9][0-9]{0,17}'], signed: true, changes: false)]
final readonly class UcpRestAction implements RequestHandlerInterface
{
    /** Agents' requests but reads by GET, per caller: two a second, over ten minutes (TransientRateLimiter). */
    public const string GUARD = 'ucp';
    /** Reads by GET, which an agent repeats while its buyer pays. */
    public const string READS = 'ucp_reads';

    public function __construct(
        private UcpService $ucp,
        private JsonResponder $responder,
        private RateLimiter $limits,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        // A checkout's answer holds the buyer's contact, address and handover link: no cache keeps it (PLAN 1009).
        return $this->answer($request)->withHeader('Cache-Control', 'no-store, private');
    }

    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        $route = RouteDefinition::fromRequest($request);
        $method = $request->getMethod();
        $id = $request->getAttribute('id');
        $operation = match (true) {
            $route->path === '/ucp/catalog/search' => 'search_catalog',
            $route->path === '/ucp/catalog/lookup' => 'lookup_catalog',
            $route->path === '/ucp/checkout-sessions' => 'create_checkout',
            $route->path === '/ucp/carts' => 'create_cart',
            str_starts_with($route->path, '/ucp/carts/') && str_ends_with($route->path, '/cancel') => 'cancel_cart',
            str_starts_with($route->path, '/ucp/carts/') => $method === 'PUT' ? 'update_cart' : 'get_cart',
            str_starts_with($route->path, '/ucp/orders/') => 'get_order',
            str_ends_with($route->path, '/complete') => 'complete_checkout',
            str_ends_with($route->path, '/cancel') => 'cancel_checkout',
            $method === 'PUT' => 'update_checkout',
            default => 'get_checkout',
        };
        $raw = (string) $request->getBody();
        $requestId = $request->getHeaderLine('Request-Id');
        try {
            if (!$this->ucp->on()) {
                throw new UcpError(404, 'not_found', 'The shop does not sell through agents.');
            }
            // Every request is counted, first of all (PLAN 1154, 1331): a catalog search is a POST that changes nothing,
            // but costs the shop a query all the same, and a read's signature is kept.
            $caller = CallerKeys::network('ip:' . ClientAddress::of($request->getServerParams()));
            $wait = $this->limits->hit($method === 'GET' ? self::READS : self::GUARD, $caller);
            if ($wait !== null) {
                return $this->failed(new UcpError(429, 'rate_limited', 'That was a lot at once. Wait a little, then try again.'), $requestId)->withHeader('Retry-After', (string) $wait);
            }
            $changes = \in_array($operation, Ucp::CHANGES, true);
            $key = $request->getHeaderLine('Idempotency-Key');
            if ($changes && $key === '') {
                throw new UcpError(400, 'idempotency_key_required', 'A change carries an Idempotency-Key.');
            }
            $arguments = $raw === '' ? [] : json_decode($raw, true);
            if (!\is_array($arguments)) {
                throw new UcpError(400, 'invalid_request', 'The body is a JSON object.');
            }
            if (\is_string($id)) {
                $arguments = ['id' => $id, 'checkout' => $arguments];
            }
            $answer = $this->ucp->call(new UcpRequest($operation, $arguments, self::agent($request->getHeaderLine('UCP-Agent')), $changes ? $key : null, $raw, SignedMessage::fromRequest($request, $this->ucp->signedAuthority()), self::bearer($request->getHeaderLine('Authorization')), $request->getHeaderLine('Accept-Language')));
        } catch (UcpError $e) {
            return $this->failed($e, $requestId);
        }
        $response = $this->responder->exact($answer['body'], $answer['status']);

        return $requestId === '' ? $response : $response->withHeader('Request-Id', mb_substr($requestId, 0, 200));
    }

    /** The profile URL in `profile="https://…"` (RFC 8941 dictionary). */
    public static function agent(string $header): string
    {
        return preg_match('/(?:^|[;,\s])profile\s*=\s*"([^"]{1,500})"/', $header, $match) === 1 ? $match[1] : '';
    }

    /**
     * The token of a buyer's account link (design 76) in the Authorization header: anything after "Bearer", so
     * that a token the shop does not know is refused, not taken for a request without one.
     */
    public static function bearer(string $header): ?string
    {
        return preg_match('/^Bearer\s+(\S{1,200})$/iD', trim($header), $match) === 1 ? $match[1] : null;
    }

    private function failed(UcpError $e, string $requestId): ResponseInterface
    {
        $response = $this->responder->exact(['code' => $e->ucpCode, 'content' => $e->getMessage()], $e->status);
        if ($e->challenge !== null) {
            $response = $response->withHeader('WWW-Authenticate', $e->challenge)->withHeader('Cache-Control', 'no-store');
        }

        return $requestId === '' ? $response : $response->withHeader('Request-Id', mb_substr($requestId, 0, 200));
    }
}
