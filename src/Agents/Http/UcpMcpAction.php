<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\Dto\UcpRequest;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * UCP's MCP binding (design 75): the same operations as tools (search_catalog, lookup_catalog, create_checkout,
 * get_checkout, update_checkout, complete_checkout, cancel_checkout), the agent's profile and idempotency key in
 * each call's `meta`. Stateless, as MCP allows: `initialize` is answered for clients that start with it, every
 * other request stands alone. A business outcome is a result; a protocol failure is error -32000 (-32001 for the
 * agent's profile), with UCP's code and words in its data.
 */
#[Route('/ucp/mcp', methods: ['POST'], capability: Route::PUBLIC, signed: true, changes: false)]
final readonly class UcpMcpAction implements RequestHandlerInterface
{
    /** MCP revisions with the initialize handshake, newest first, and the stateless one. */
    public const array REVISIONS = ['2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26'];
    /** The refusals of AgentSignatures. */
    private const array SIGNATURE_CODES = ['signature_missing', 'signature_invalid', 'key_not_found', 'digest_mismatch', 'algorithm_unsupported'];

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
        $message = json_decode((string) $request->getBody(), true);
        if (!\is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !\is_string($message['method'] ?? null)) {
            return $this->responder->exact(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'A JSON-RPC 2.0 request.']], 400);
        }
        $id = $message['id'] ?? null;
        if ($id === null) {
            // A notification: nothing is answered.
            return $this->responder->exact(null, 202);
        }
        if (!$this->ucp->on()) {
            return $this->responder->exact(self::error($id, -32000, 'not_found', 'The shop does not sell through agents.'), 404);
        }
        $params = \is_array($message['params'] ?? null) ? $message['params'] : [];

        $answer = match ($message['method']) {
            'initialize' => ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'protocolVersion' => \is_string($params['protocolVersion'] ?? null) && \in_array($params['protocolVersion'], self::REVISIONS, true) ? $params['protocolVersion'] : self::REVISIONS[1],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'orillacart-ucp', 'version' => '1.0.0'],
            ]],
            'ping' => ['jsonrpc' => '2.0', 'id' => $id, 'result' => new \stdClass()],
            'tools/list' => ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => self::tools()]],
            'tools/call' => $this->call($id, $params, $request),
            default => ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'No such method.']],
        };
        // A signature that does not hold is said in the HTTP status too, which UCP reads first over MCP.
        $status = \is_int($answer['status'] ?? null) ? $answer['status'] : 200;
        // And so is a buyer's link that does not hold, with how to go on (design 76).
        $challenge = \is_string($answer['challenge'] ?? null) ? $answer['challenge'] : null;
        unset($answer['status'], $answer['challenge']);
        $response = $this->responder->exact($answer, $status);

        return $challenge === null ? $response : $response->withHeader('WWW-Authenticate', $challenge)->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(mixed $id, array $params, ServerRequestInterface $request): array
    {
        $name = \is_string($params['name'] ?? null) ? $params['name'] : '';
        $arguments = \is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $meta = \is_array($arguments['meta'] ?? null) ? $arguments['meta'] : [];
        unset($arguments['meta']);
        $agent = \is_array($meta['ucp-agent'] ?? null) && \is_string($meta['ucp-agent']['profile'] ?? null) ? $meta['ucp-agent']['profile'] : '';
        $key = \is_string($meta['idempotency-key'] ?? null) ? $meta['idempotency-key'] : null;
        if (!\in_array($name, array_column(self::tools(), 'name'), true)) {
            return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32602, 'message' => 'No such tool.']];
        }
        try {
            // Every tool's call is counted, as every REST request but a GET is (PLAN 1154): a catalog search changes
            // nothing, but costs the shop a query all the same.
            if ($this->limits->hit(UcpRestAction::GUARD, CallerKeys::network('ip:' . ClientAddress::of($request->getServerParams()))) !== null) {
                throw new UcpError(429, 'rate_limited', 'That was a lot at once. Wait a little, then try again.');
            }
            // A signed request names its agent in the UCP-Agent header, which the signature covers, and that is
            // the one it acts as: naming another in the message would borrow the other's name with one's own key.
            $named = UcpRestAction::agent($request->getHeaderLine('UCP-Agent'));
            if ($named !== '' && $named !== $agent && $request->getHeaderLine('Signature-Input') !== '') {
                throw new UcpError(400, 'invalid_agent', 'The UCP-Agent header and the message name different profiles.');
            }
            $answer = $this->ucp->call(new UcpRequest($name, $arguments, $agent, $key, (string) json_encode($arguments), SignedMessage::fromRequest($request, $this->ucp->signedAuthority()), UcpRestAction::bearer($request->getHeaderLine('Authorization')), $request->getHeaderLine('Accept-Language')));
        } catch (UcpError $e) {
            return self::error($id, match (true) {
                \in_array($e->ucpCode, ['profile_unreachable', 'profile_malformed', 'version_unsupported', 'invalid_agent'], true) => -32001,
                \in_array($e->ucpCode, ['digest_mismatch', 'algorithm_unsupported'], true) => -32600,
                default => -32000,
            }, $e->ucpCode, $e->getMessage()) + (\in_array($e->ucpCode, self::SIGNATURE_CODES, true) || $e->challenge !== null ? ['status' => $e->status] : []) + ($e->challenge !== null ? ['challenge' => $e->challenge] : []);
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'content' => [['type' => 'text', 'text' => (string) json_encode($answer['body'], \JSON_UNESCAPED_SLASHES)]],
            'structuredContent' => $answer['body'],
            'isError' => false,
        ]];
    }

    /** @return array<string, mixed> */
    private static function error(mixed $id, int $code, string $ucpCode, string $content): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $content, 'data' => ['code' => $ucpCode, 'content' => $content]]];
    }

    /** @return list<array{name: string, description: string, inputSchema: array<string, mixed>}> */
    public static function tools(): array
    {
        $meta = ['type' => 'object', 'description' => 'ucp-agent: { profile: "https://…" }; idempotency-key for completing and cancelling'];
        $checkout = ['type' => 'object', 'description' => 'line_items [{ item: { id }, quantity }], buyer { email, first_name, last_name, phone_number }, fulfillment { methods: [{ type: "shipping", destinations: [{ id, street_address, address_locality, address_region, postal_code, address_country }], selected_destination_id, groups: [{ selected_option_id }] }] }'];
        $id = ['type' => 'string', 'description' => 'The checkout session, chk_…'];

        return [
            ['name' => 'search_catalog', 'description' => 'Products shoppers find: query, filters { categories, price { min, max } in minor units }, pagination { cursor, limit up to 24 }.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'query' => ['type' => 'string'], 'filters' => ['type' => 'object'], 'pagination' => ['type' => 'object']], 'required' => ['meta']]],
            ['name' => 'lookup_catalog', 'description' => 'Products by their or their variants\' ids.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'ids' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['meta', 'ids']]],
            ['name' => 'create_checkout', 'description' => 'A checkout session of the variants and quantities given; the buyer pays at the shop through its continue_url.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'checkout' => $checkout], 'required' => ['meta', 'checkout']]],
            ['name' => 'get_checkout', 'description' => 'The checkout session as it is now.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => $id], 'required' => ['meta', 'id']]],
            ['name' => 'update_checkout', 'description' => 'The whole checkout session again: lines, buyer and fulfilment as given.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => $id, 'checkout' => $checkout], 'required' => ['meta', 'id', 'checkout']]],
            ['name' => 'complete_checkout', 'description' => 'The shop takes no delegated payment: this answers where the buyer completes it (continue_url).', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => $id, 'checkout' => ['type' => 'object']], 'required' => ['meta', 'id']]],
            ['name' => 'cancel_checkout', 'description' => 'Ends the checkout session and empties its cart.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => $id], 'required' => ['meta', 'id']]],
            ['name' => 'create_cart', 'description' => 'A cart to gather items in before anyone is asked to buy: cart { line_items [{ item: { id }, quantity }], context }. Totals are an estimate. create_checkout with cart_id makes the checkout of it.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'cart' => ['type' => 'object']], 'required' => ['meta', 'cart']]],
            ['name' => 'get_cart', 'description' => 'The cart as it is now.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => ['type' => 'string', 'description' => 'The cart, cart_…']], 'required' => ['meta', 'id']]],
            ['name' => 'update_cart', 'description' => 'The whole cart again: its lines as given.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => ['type' => 'string', 'description' => 'The cart, cart_…'], 'cart' => ['type' => 'object']], 'required' => ['meta', 'id', 'cart']]],
            ['name' => 'cancel_cart', 'description' => 'Ends the cart, and the checkout made from it; answers it as it was.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => ['type' => 'string', 'description' => 'The cart, cart_…']], 'required' => ['meta', 'id']]],
            ['name' => 'get_order', 'description' => 'The order a buyer placed from one of your checkout sessions, as it is now: that session\'s items, what of them shipped, with tracking, and what was refunded. Answered to a signed request, or to the token of a buyer who linked their account and lets you read their orders, which reads the whole order.', 'inputSchema' => ['type' => 'object', 'properties' => ['meta' => $meta, 'id' => ['type' => 'string', 'description' => 'The order\'s id, as the completed session gave it']], 'required' => ['meta', 'id']]],
        ];
    }
}
