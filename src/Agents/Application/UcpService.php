<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\AgentCaller;
use OrillaCart\Agents\Application\Dto\CatalogSearch;
use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Application\Dto\UcpRequest;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Http\Signatures\SignedMessage;
use OrillaCart\Shared\I18n\AskedLanguage;
use Psr\Clock\ClockInterface;

/**
 * The shop as a UCP business (design 75): its profile, and each operation an agent asks for over REST or MCP. An
 * agent names its profile on every request; the shop reads it and answers with the capabilities both have. A
 * change carries an idempotency key: the same key and body is answered as before, the same key with another body
 * is a conflict.
 */
final readonly class UcpService
{
    /**
     * Answers that are no trouble of the agent's: nothing there, too much at once, a key being answered, the buyer's
     * turn, a platform the owner turned away.
     */
    private const array UNREMARKABLE = ['not_found', 'rate_limited', 'idempotency_in_progress', 'payment_required', 'identity_required', 'platform_blocked'];

    /** The operations about one session, named by its id. */
    private const array OF_A_SESSION = ['get_checkout', 'update_checkout', 'complete_checkout', 'cancel_checkout', 'get_cart', 'update_cart', 'cancel_cart'];

    public function __construct(
        private AgentCommerceSwitch $switch,
        private PlatformProfiles $profiles,
        private IdempotentAnswers $answers,
        private AgentCatalog $catalog,
        private AgentCheckouts $checkouts,
        private AgentEndpoints $endpoints,
        private AgentSignatures $signatures,
        private ShopSigningKeys $keys,
        private Currencies $currencies,
        private AgentOrders $orders,
        private AgentErrors $errors,
        private ClockInterface $clock,
        private AgentLinks $links,
        private LinkEndpoints $linkEndpoints,
        private AskedLanguage $language,
        private ServedPlatforms $served,
    ) {}

    public function on(): bool
    {
        return $this->switch->on();
    }

    /**
     * /.well-known/ucp: the services, the capabilities, (none yet) the payment handlers, and the shop's public keys.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        $capabilities = [];
        foreach (Ucp::CAPABILITIES as $name => $capability) {
            $capabilities[$name] = [['version' => Ucp::VERSION, 'spec' => Ucp::url($capability['spec']), 'schema' => Ucp::url($capability['schema'])] + (isset($capability['extends']) ? ['extends' => $capability['extends']] : [])];
        }

        if ($this->links->on()) {
            // Design 76: the scopes a buyer can allow; an operation is never refused for lacking a link.
            $capabilities[AgentLinks::CAPABILITY] = [[
                'version' => Ucp::VERSION,
                'spec' => Ucp::url('specification/common/identity-linking/'),
                'schema' => Ucp::url('schemas/common/identity_linking.json'),
                'config' => ['scopes' => array_fill_keys(AgentLinks::SCOPES, new \stdClass())],
            ]];
        }

        // The shop's public keys, beside the `ucp` member as UCP places them: what it signs is checked with them.
        $keys = $this->keys->published();

        return ['ucp' => [
            'version' => Ucp::VERSION,
            'services' => [Ucp::SERVICE => [
                ['version' => Ucp::VERSION, 'transport' => 'rest', 'endpoint' => $this->endpoints->rest(), 'schema' => Ucp::url('services/shopping/rest.openapi.json'), 'spec' => Ucp::url('specification/overview/')],
                ['version' => Ucp::VERSION, 'transport' => 'mcp', 'endpoint' => $this->endpoints->mcp(), 'schema' => Ucp::url('services/shopping/mcp.openrpc.json'), 'spec' => Ucp::url('specification/overview/')],
            ]],
            'capabilities' => $capabilities,
            'payment_handlers' => new \stdClass(),
        ]] + ($keys === [] ? [] : ['keys' => $keys]);
    }

    /**
     * The shop's own address as a signature names it (@authority): what an agent signs a request for, whatever Host
     * the request says it was sent to.
     */
    public function signedAuthority(): string
    {
        return SignedMessage::authorityOf($this->endpoints->rest());
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     *
     * @throws UcpError
     */
    public function call(UcpRequest $request): array
    {
        $proven = false;
        $tags = self::languages($request);
        // The session keeps the language with the cart (PLAN 1177): the shop's code for it, found here among the
        // shop's own, in place of the tags the agent wrote; a language the shop has not is not kept.
        $chosen = new UcpRequest($request->operation, self::keepingLanguage($request->arguments, $this->language->best($tags)?->code), $request->agent, $request->key, $request->body, $request->message, $request->bearer, $request->languages);
        try {
            // In the language the buyer reads, where the shop has it (PLAN 1017): the products' names and the
            // messages, as the storefront answers a shopper in theirs.
            $answer = $this->language->in($tags, function () use ($chosen, &$proven): array {
                return $this->answered($chosen, $proven);
            });
        } catch (UcpError $e) {
            $this->met($request, $proven, $e->ucpCode, $e->getMessage());

            throw $e;
        }
        // An answer that is an error whole: what a session still lacks (the buyer's email) is its state, no failure.
        $failed = \is_array($answer['body']['ucp'] ?? null) && ($answer['body']['ucp']['status'] ?? null) === 'error';
        foreach ($failed && \is_array($answer['body']['messages'] ?? null) ? $answer['body']['messages'] : [] as $said) {
            if (\is_array($said) && ($said['type'] ?? null) === 'error' && \is_string($said['code'] ?? null)) {
                $this->met($request, $proven, $said['code'], \is_string($said['content'] ?? null) ? $said['content'] : '');
            }
        }

        return $answer;
    }

    /**
     * The operation's checkout or cart with its context's language as the shop's code for it, or without one when
     * the shop has none of those asked: AgentCheckouts keeps it with the session, and reads no tag of the agent's.
     *
     * @param array<mixed> $arguments
     *
     * @return array<mixed>
     */
    private static function keepingLanguage(array $arguments, ?string $code): array
    {
        $kept = static function (array $given) use ($code): array {
            if (!\is_array($given['context'] ?? null) && $code === null) {
                return $given;
            }
            $context = \is_array($given['context'] ?? null) ? $given['context'] : [];
            unset($context['language']);
            $given['context'] = $code === null ? $context : ['language' => $code] + $context;

            return $given;
        };
        $nested = false;
        foreach (['checkout', 'cart'] as $part) {
            if (\is_array($arguments[$part] ?? null)) {
                $arguments[$part] = $kept($arguments[$part]);
                $nested = true;
            }
        }

        // REST's body is the checkout or the cart itself.
        return $nested ? $arguments : $kept($arguments);
    }

    /**
     * The languages the buyer reads: UCP's context.language where the operation names it, which stands over the
     * request's Accept-Language, as UCP says.
     */
    private static function languages(UcpRequest $request): string
    {
        $arguments = $request->arguments;
        foreach ([$arguments, $arguments['checkout'] ?? null, $arguments['cart'] ?? null] as $given) {
            $context = \is_array($given) && \is_array($given['context'] ?? null) ? $given['context'] : [];
            if (\is_string($context['language'] ?? null) && trim($context['language']) !== '') {
                return $context['language'];
            }
        }

        return $request->languages;
    }

    /**
     * Kept for the owner, who sees what stops agents buying (PLAN 695): not what says nothing of an agent's trouble
     * (nothing there, too many at once, the buyer's turn to pay). Under the platform its profile names only when a
     * signature proved the request is that platform's: anyone may name any profile, so an unsigned request's error
     * is kept as one of an unproven caller, and those are few on the list (AgentErrors::UNPROVEN_KEPT).
     */
    private function met(UcpRequest $request, bool $proven, string $code, string $text): void
    {
        if (!isset(Ucp::OPERATIONS[$request->operation]) || \in_array($code, self::UNREMARKABLE, true) || !$this->switch->on()) {
            return;
        }
        $platform = AgentErrors::UNPROVEN;
        if ($proven) {
            $host = preg_match('#^https://[^\s]+$#D', $request->agent) === 1 ? parse_url($request->agent, \PHP_URL_HOST) : null;
            if (!\is_string($host) || $host === '') {
                return;
            }
            $platform = strtolower($host);
        }
        $this->errors->met($platform, $request->operation, $code, $text, $this->clock->now());
    }

    /**
     * @param bool $proven set when a signature proved the request is the named platform's
     *
     * @return array{status: int, body: array<string, mixed>}
     *
     * @throws UcpError
     */
    private function answered(UcpRequest $request, bool &$proven): array
    {
        [$operation, $arguments, $agent, $key, $body, $message, $bearer] = [$request->operation, $request->arguments, $request->agent, $request->key, $request->body, $request->message, $request->bearer];
        if (!$this->switch->on() || !isset(Ucp::OPERATIONS[$operation])) {
            throw new UcpError(404, 'not_found', 'The shop does not sell through agents.');
        }
        if (preg_match('#^https://[^\s]+$#D', $agent) !== 1) {
            throw new UcpError(400, 'invalid_agent', 'Name your profile: UCP-Agent: profile="https://…".');
        }
        // The owner's choice of platforms (PLAN 674), before the profile is fetched or anything is read for it.
        if (!$this->served->serves($agent)) {
            throw new UcpError(403, 'platform_blocked', 'This shop does not sell through this platform\'s agents.');
        }
        // A session that is not there is answered before anything is kept for the request: no signature is taken, no
        // idempotency key claimed (PLAN 1331).
        $missing = $this->missing($operation, $arguments, $agent);
        if ($missing !== null) {
            return $missing;
        }
        // A buyer's account link (design 76): the token says whom the request acts for, or the request is refused;
        // it is never read as a request without one.
        $buyer = $bearer === null ? null : $this->buyer($bearer, $operation);
        // Before anything is read or changed for it: a request that says it is signed is the agent's own, whole.
        // What is answered to a signed request only is also answered to the buyer's own link.
        // Only a signature of the whole request proves the profile named is the caller's: one that covers less says
        // who sent it, and not what was sent.
        $proven = $this->signatures->check($message, $agent, \in_array($operation, Ucp::SIGNED, true) && $buyer === null);
        $capabilities = $this->negotiate($this->profiles->fetch($agent), $operation);
        if ($capabilities === []) {
            return ['status' => 200, 'body' => ['ucp' => ['version' => Ucp::VERSION, 'status' => 'error', 'capabilities' => new \stdClass()], 'messages' => [['type' => 'error', 'code' => 'capabilities_incompatible', 'content' => 'Your profile names none of the capabilities this operation needs, at version ' . Ucp::VERSION . '.', 'severity' => 'unrecoverable']]]];
        }
        // MCP asks for a key on completing and cancelling; REST on every change (UcpRestAction).
        if ($key === null && \in_array($operation, ['complete_checkout', 'cancel_checkout', 'cancel_cart'], true)) {
            throw new UcpError(400, 'idempotency_key_required', 'Completing or cancelling carries an idempotency key.');
        }
        $changes = $key !== null && \in_array($operation, Ucp::CHANGES, true);
        if ($changes) {
            if ($key === '' || \strlen($key) > 255) {
                throw new UcpError(400, 'idempotency_key_required', 'An idempotency key is 1 to 255 characters.');
            }
            // A key is its caller's, for the session it named: another agent, or another session, that sends the same
            // key is not answered with what this one was.
            // And its buyer's link: an answer made for a linked buyer is not repeated to a request without the token,
            // nor one to a signed request to one that proves nothing.
            $key = implode('|', [$operation, $agent, \is_string($arguments['id'] ?? null) ? $arguments['id'] : '', ($proven ? 'signed' : '') . ($buyer === null ? '' : 'link:' . $buyer->linkId), $key]);
            // Claimed before it runs, in one step the database decides: two requests with the key sent at once do
            // not both run it (PLAN 1011).
            $known = $this->answers->claim($key, hash('sha256', $body));
            if ($known !== null) {
                if (!hash_equals($known['body'], hash('sha256', $body))) {
                    throw new UcpError(409, 'idempotency_conflict', 'This Idempotency-Key was used with another request.');
                }
                if ($known['answer'] === null) {
                    throw new UcpError(409, 'idempotency_in_progress', 'The request with this Idempotency-Key is still being answered: send it again in a moment.');
                }

                // Kept as text, where an empty object reads back as an empty list.
                $envelope = $known['answer']['body']['ucp'] ?? null;
                if (\is_array($envelope) && isset($envelope['payment_handlers'])) {
                    $known['answer']['body']['ucp'] = array_replace($envelope, ['payment_handlers' => new \stdClass()]);
                }

                return $known['answer'];
            }
        }
        try {
            $answer = $this->run($operation, $arguments, new AgentCaller($agent, $proven, $buyer));
        } catch (UcpError $e) {
            // Refused before anything changed: a retry may run it. What broke in the middle keeps its claim until
            // it runs out, so a retry is not run on top of half a change at once.
            if ($changes) {
                $this->answers->release((string) $key);
            }

            throw $e;
        }
        $answer['body'] = ['ucp' => ['version' => Ucp::VERSION, 'status' => ($answer['body']['error'] ?? false) === true ? 'error' : 'success', 'capabilities' => $capabilities] + self::handlers($operation)] + array_diff_key($answer['body'], ['error' => true]);
        if ($changes) {
            $this->answers->keep((string) $key, hash('sha256', $body), $answer);
        }

        return $answer;
    }

    /**
     * The answer to a request about a session that is not there, a checkout or a cart, or that makes a checkout of
     * such a cart; null when it is there, or the operation is about none.
     *
     * @param array<mixed> $arguments
     *
     * @return array{status: int, body: array<string, mixed>}|null
     *
     * @throws UcpError 404 for a checkout
     */
    private function missing(string $operation, array $arguments, string $agent): ?array
    {
        if ($operation === 'create_checkout') {
            $id = (\is_array($arguments['checkout'] ?? null) ? $arguments['checkout'] : $arguments)['cart_id'] ?? null;
        } elseif (\in_array($operation, self::OF_A_SESSION, true)) {
            $id = $arguments['id'] ?? '';
        } else {
            return null;
        }
        if ($id === null || (\is_string($id) && $this->checkouts->exists($id))) {
            return null;
        }
        if (str_ends_with($operation, '_checkout') && $operation !== 'create_checkout') {
            throw UcpError::notFound();
        }

        return ['status' => 200, 'body' => ['ucp' => ['version' => Ucp::VERSION, 'status' => 'error', 'capabilities' => new \stdClass()] + self::handlers($operation)] + array_diff_key($this->checkouts->getCart(\is_string($id) ? $id : '', new AgentCaller($agent)), ['error' => true])];
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    private function run(string $operation, array $arguments, AgentCaller $caller): array
    {
        $id = \is_string($arguments['id'] ?? null) ? $arguments['id'] : '';
        $checkout = \is_array($arguments['checkout'] ?? null) ? $arguments['checkout'] : $arguments;
        // MCP names it `cart`; REST's body is the cart.
        $cart = \is_array($arguments['cart'] ?? null) ? $arguments['cart'] : $checkout;

        return match ($operation) {
            'search_catalog' => ['status' => 200, 'body' => $this->search($arguments, self::pricedFor($caller->buyer))],
            'lookup_catalog' => ['status' => 200, 'body' => $this->priceFor($arguments)->lookup(array_values(array_filter(\is_array($arguments['ids'] ?? null) ? $arguments['ids'] : [], is_string(...))), self::pricedFor($caller->buyer))],
            'create_checkout' => self::created($this->checkouts->create($checkout, $caller)),
            'get_checkout' => ['status' => 200, 'body' => $this->checkouts->get($id, $caller)],
            'update_checkout' => ['status' => 200, 'body' => $this->checkouts->update($id, $checkout, $caller)],
            'complete_checkout' => ['status' => 200, 'body' => $this->checkouts->complete($id, $caller)],
            'get_order' => ['status' => 200, 'body' => $this->orders->get($id, $caller)],
            'create_cart' => self::created($this->checkouts->createCart($cart, $caller)),
            'get_cart' => ['status' => 200, 'body' => $this->checkouts->getCart($id, $caller)],
            'update_cart' => ['status' => 200, 'body' => $this->checkouts->updateCart($id, $cart, $caller)],
            'cancel_cart' => ['status' => 200, 'body' => $this->checkouts->cancelCart($id, $caller)],
            default => ['status' => 200, 'body' => $this->checkouts->cancel($id, $caller)],
        };
    }

    /**
     * Whom a request's token acts for, allowed what the operation needs.
     *
     * @throws UcpError 401 identity_required for a token that is wrong, ran out or was taken back; 403
     *                  insufficient_scope for one the buyer did not allow this to. Both say how to go on, as
     *                  RFC 6750 writes it.
     */
    private function buyer(#[\SensitiveParameter] string $bearer, string $operation): LinkedBuyer
    {
        $challenge = \sprintf('Bearer realm="%s", resource_metadata="%s"', $this->links->issuer() ?? $this->endpoints->rest(), $this->linkEndpoints->resourceMetadata());
        $buyer = $this->links->authenticate($bearer);
        if ($buyer === null) {
            throw new UcpError(401, 'identity_required', 'The buyer\'s link does not hold: its token is wrong or ran out, or the buyer unlinked. Refresh the token, or ask the buyer to link again.', $challenge . ', error="invalid_token"');
        }
        $needs = AgentLinks::NEEDS[$operation] ?? null;
        if ($needs !== null && !$buyer->may($needs)) {
            throw new UcpError(403, 'insufficient_scope', \sprintf('The buyer did not allow this: it needs the scope %s.', $needs), $challenge . \sprintf(', error="insufficient_scope", scope="%s"', $needs));
        }

        return $buyer;
    }

    /**
     * Whose prices the catalogue shows (PLAN 1020): the linked buyer's own, when they let the agent gather a cart
     * or a checkout for them, so what search says an item costs is what the session will. A link that only reads
     * orders is shown what any visitor is.
     */
    private static function pricedFor(?LinkedBuyer $buyer): ?int
    {
        return $buyer !== null && ($buyer->may(AgentLinks::CART) || $buyer->may(AgentLinks::CHECKOUT)) ? $buyer->customerId : null;
    }

    /**
     * @param array<string, mixed> $made
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    private static function created(array $made): array
    {
        return ['status' => ($made['error'] ?? false) === true ? 200 : 201, 'body' => $made];
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function search(array $arguments, ?int $customer): array
    {
        $filters = \is_array($arguments['filters'] ?? null) ? $arguments['filters'] : [];
        $price = \is_array($filters['price'] ?? null) ? $filters['price'] : [];
        $pagination = \is_array($arguments['pagination'] ?? null) ? $arguments['pagination'] : [];
        $categories = array_values(array_filter(\is_array($filters['categories'] ?? null) ? $filters['categories'] : [], is_string(...)));
        $limit = \is_int($pagination['limit'] ?? null) ? $pagination['limit'] : 10;
        $this->priceFor($arguments);

        return $this->catalog->search(new CatalogSearch(
            query: \is_string($arguments['query'] ?? null) ? $arguments['query'] : null,
            categories: $categories,
            priceMin: \is_int($price['min'] ?? null) ? $price['min'] : null,
            priceMax: \is_int($price['max'] ?? null) ? $price['max'] : null,
            cursor: \is_string($pagination['cursor'] ?? null) ? $pagination['cursor'] : null,
            limit: max(1, min(24, $limit)),
            // A filter of the shop's own, as UCP lets a business add: only what can be bought now (PLAN 677).
            inStock: ($filters['in_stock'] ?? null) === true,
            // And the filters shoppers see beside the product list, by the names they see (PLAN 1022).
            brands: self::words($filters['brands'] ?? null),
            options: self::chosen($filters['options'] ?? null),
        ), $customer);
    }

    /**
     * The ways to pay through the agent, which UCP wants named in every answer about a checkout: none, the buyer
     * pays at the shop.
     *
     * @return array{payment_handlers?: \stdClass}
     */
    private static function handlers(string $operation): array
    {
        return \in_array(Ucp::CHECKOUT, Ucp::OPERATIONS[$operation], true) ? ['payment_handlers' => new \stdClass()] : [];
    }

    /**
     * The first strings of a list an agent gave, each within what a name takes; one string is a list of one.
     *
     * @return list<string>
     */
    private static function words(mixed $given): array
    {
        $words = [];
        foreach (\is_string($given) ? [$given] : (\is_array($given) ? $given : []) as $word) {
            if (\is_string($word) && trim($word) !== '' && mb_strlen($word) <= 100) {
                $words[] = trim($word);
            }
        }

        return \array_slice(array_values(array_unique($words)), 0, 20);
    }

    /**
     * The shop's filters an agent chose: the first ten, by name.
     *
     * @return array<string, list<string>>
     */
    private static function chosen(mixed $given): array
    {
        $chosen = [];
        foreach (\is_array($given) ? $given : [] as $name => $values) {
            $values = self::words($values);
            if (\is_string($name) && trim($name) !== '' && mb_strlen($name) <= 100 && $values !== [] && \count($chosen) < 10) {
                $chosen[trim($name)] = $values;
            }
        }

        return $chosen;
    }

    /**
     * The catalogue, priced in the currency the agent says the buyer prefers (UCP's context.currency) when the
     * shop offers it.
     *
     * @param array<mixed> $arguments
     */
    private function priceFor(array $arguments): AgentCatalog
    {
        $context = \is_array($arguments['context'] ?? null) ? $arguments['context'] : [];
        $currency = \is_string($context['currency'] ?? null) ? strtoupper($context['currency']) : '';
        if (Currency::isCode($currency)) {
            $this->currencies->preferFor($currency);
        }

        return $this->catalog;
    }

    /**
     * The capabilities both name, at a version both have, among those the operation answers with; an extension
     * whose parent is not among them is left out.
     *
     * @param array<string, mixed> $platform the agent's `ucp` member
     *
     * @return array<string, list<array{version: string}>>
     */
    private function negotiate(array $platform, string $operation): array
    {
        $theirs = \is_array($platform['capabilities'] ?? null) ? $platform['capabilities'] : [];
        $common = [];
        foreach (Ucp::OPERATIONS[$operation] as $name) {
            $versions = \is_array($theirs[$name] ?? null) ? array_column(array_filter($theirs[$name], is_array(...)), 'version') : [];
            if (\in_array(Ucp::VERSION, $versions, true)) {
                $common[$name] = [['version' => Ucp::VERSION]];
            }
        }
        foreach (Ucp::CAPABILITIES as $name => $capability) {
            if (isset($common[$name], $capability['extends']) && !isset($common[$capability['extends']])) {
                unset($common[$name]);
            }
        }

        return $common;
    }
}
