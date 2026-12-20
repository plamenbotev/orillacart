<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\AgentReply;
use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Domain\AgentActivityDay;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Agents\Domain\Event\AgentCheckoutCompleted;
use OrillaCart\Cart\Application\CartAdding;
use OrillaCart\Cart\Application\CartClearing;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Application\ShopCatalog;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Checkout\Application\CheckoutSummary;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\ShippingChoiceView;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Forms\Application\Dto\AskedField;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderSource;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\InvalidFields;
use OrillaCart\Shared\Domain\MinorUnits;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Shoppers' agents' checkout sessions in UCP's shape (design 75). A session is one of the shop's carts: the lines
 * the agent asks for are added as a shopper adds them, refused for the reasons the shop refuses them, and priced
 * by the shop's checkout summary at the address the agent gives. With no delegated payment, a session holding all
 * it needs asks for the buyer (requires_escalation): its continue_url hands the cart to their browser, at the
 * shop's checkout, where they pay as any customer does. The order placed from the cart completes it.
 *
 * @phpstan-type Answer array<string, mixed>
 */
final readonly class AgentCheckouts
{
    /** A simple product's id, or a variation's with its product's. */
    public const string ITEM = '/^prod_([1-9][0-9]{0,9})(?:_var_([1-9][0-9]{0,9}))?$/';
    /** The fields of an address UCP writes, and what the shop's checkout calls them. */
    /** What a session keeps of what the agent was shown, for once its cart is no longer the agent's to read. */
    /** The totals of nothing: UCP wants a subtotal and a total in every answer. */
    private const array NOTHING = [['type' => 'subtotal', 'amount' => 0], ['type' => 'total', 'amount' => 0]];
    private const array SHOWN = ['currency' => true, 'line_items' => true, 'totals' => true, 'fulfillment' => true];
    /** How often a reply is priced again when another request showed the session meanwhile (design 79). */
    private const int REPLY_TRIES = 3;
    public const array ADDRESS = ['first_name' => 'first_name', 'last_name' => 'last_name', 'street_address' => 'street', 'extended_address' => 'street2', 'address_locality' => 'city', 'address_region' => 'state', 'postal_code' => 'postcode', 'address_country' => 'country', 'phone_number' => 'phone'];

    public function __construct(
        private AgentCheckoutRepository $sessions,
        private CartReads $carts,
        private CartAdding $adding,
        private CartClearing $clearing,
        private CheckoutSummary $checkout,
        private ShopCatalog $catalog,
        private Currencies $currencies,
        private OrderLinks $links,
        private AgentEndpoints $endpoints,
        private Translations $translations,
        private ClockInterface $clock,
        private OrderService $orders,
        private EventDispatcherInterface $events,
        private AgentActivityLog $activity,
        private CustomerService $customers,
        private Transactions $transactions,
    ) {}

    /**
     * @param array<mixed> $checkout as the agent sent it
     *
     * @return Answer the session, or an error envelope's body when nothing could be put in a cart
     *
     * @throws UcpError 400 for a request that is not a checkout
     */
    public function create(array $checkout, string $agent, ?LinkedBuyer $linked = null): array
    {
        if (\array_key_exists('cart_id', $checkout)) {
            return $this->replied($this->transactions->run(fn(): AgentReply|array => $this->fromCart($checkout, $linked)));
        }
        $lines = self::lineItems($checkout);

        // The cart and the session are kept together, or neither; what the agent is shown of it is priced after.
        return $this->replied($this->transactions->run(function () use ($checkout, $agent, $linked, $lines): AgentReply|array {
            $context = $this->context($checkout, []);
            $this->priceFor($context ?? []);
            [$token, $messages] = $this->fill(null, $lines);
            $cartId = $token === null ? null : $this->carts->contents(new CartOwner($token))?->cartId;
            if ($token === null || $cartId === null) {
                return ['error' => true, 'messages' => $messages !== [] ? $messages : [$this->message('error', 'item_unavailable', new Text('None of the items can be ordered.'), 'unrecoverable')], 'continue_url' => $this->endpoints->shop()];
            }
            $session = new AgentCheckout(AgentCheckout::newId(), $cartId, $token, $agent, $this->clock->now());
            if ($linked !== null) {
                $session->linkedTo($linked->linkId, $linked->customerId);
            }
            [$buyer, $address, $option] = self::details($checkout, ...$this->known($session));
            $session->set($buyer, $address, $option, $this->clock->now());
            $session->hinted($context, self::attribution($checkout), $this->clock->now());
            $this->sessions->save($session);
            $this->counted($session, AgentActivityDay::STARTED);

            return new AgentReply($session->id(), $messages);
        }));
    }

    /**
     * A checkout from a cart the agent gathered (PLAN 676): the cart's lines and hints are the checkout's, whatever
     * else the request names for them; the buyer and where it ships, which a cart has not, are taken from it. The
     * cart becomes the checkout, once: asked again, the same checkout answers, as it is.
     *
     * @param array<mixed> $checkout
     *
     * @return AgentReply|Answer
     */
    private function fromCart(array $checkout, ?LinkedBuyer $linked): AgentReply|array
    {
        $session = \is_string($checkout['cart_id']) ? $this->cartSession($checkout['cart_id'], $linked) : null;
        if ($session === null) {
            return $this->noCart();
        }
        if ($session->isCart() && $this->sessions->leaveCartStage($session, $this->clock->now())) {
            if (!$session->isClaimed()) {
                [$buyer, $address, $option] = self::details($checkout, ...$this->known($session));
                $session->set($buyer, $address, $option, $this->clock->now());
                $this->sessions->save($session);
            }
            $this->counted($session, AgentActivityDay::STARTED);
        }

        return new AgentReply($session->id());
    }

    /**
     * A cart for an agent to gather items in, before anyone is asked to buy: one of the shop's carts, priced as
     * a visitor sees prices, with totals that are an estimate until a checkout knows where it ships.
     *
     * @param array<mixed> $cart as the agent sent it
     *
     * @return Answer the cart, or an error envelope's body when nothing could be put in it
     *
     * @throws UcpError 400 for a request that is not a cart
     */
    public function createCart(array $cart, string $agent, ?LinkedBuyer $linked = null): array
    {
        $lines = self::lineItems($cart);

        return $this->replied($this->transactions->run(function () use ($cart, $agent, $linked, $lines): AgentReply|array {
            $context = $this->context($cart, []);
            $this->priceFor($context ?? []);
            [$token, $messages] = $this->fill(null, $lines);
            $cartId = $token === null ? null : $this->carts->contents(new CartOwner($token))?->cartId;
            if ($token === null || $cartId === null) {
                return ['error' => true, 'messages' => $messages !== [] ? $messages : [$this->message('error', 'item_unavailable', new Text('None of the items can be ordered.'), 'unrecoverable')], 'continue_url' => $this->endpoints->shop()];
            }
            $session = AgentCheckout::cart($cartId, $token, $agent, $this->clock->now());
            if ($linked !== null) {
                $session->linkedTo($linked->linkId, $linked->customerId);
            }
            $session->hinted($context, self::attribution($cart), $this->clock->now());
            $this->sessions->save($session);

            return new AgentReply($session->id(), $messages);
        }), asCart: true);
    }

    /** @return Answer reading a cart keeps what the agent was shown of it, so it is a change too */
    public function getCart(string $id, ?LinkedBuyer $linked = null): array
    {
        $session = $this->cartSession($id, $linked);

        return $session === null ? $this->noCart() : $this->reply(new AgentReply($session->id()), asCart: true);
    }

    /**
     * The whole cart again: its lines as given. A checkout made from it has them too.
     *
     * @param array<mixed> $cart
     *
     * @return Answer
     *
     * @throws UcpError 400 for a request that is not a cart
     */
    public function updateCart(string $id, array $cart, ?LinkedBuyer $linked = null): array
    {
        return $this->replied($this->transactions->run(function () use ($id, $cart, $linked): AgentReply|array {
            $session = $this->cartSession($id, $linked);
            if ($session === null) {
                return $this->noCart();
            }
            $lines = self::lineItems($cart);
            $context = $this->context($cart, $session->context());
            $this->priceFor($context ?? $session->context());
            // Only while the cart is still the agent's: a buyer who logged in with it has it now.
            if ($session->isClaimed() || !$this->clearing->clearVisitors($session->cartToken())) {
                return new AgentReply($session->id(), [$this->message('error', 'checkout_closed', new Text('The buyer has this cart in their account at the shop: it changes there.'), 'requires_buyer_input')]);
            }
            [, $messages] = $this->fill($session->cartToken(), $lines);
            $session->hinted($context, self::attribution($cart), $this->clock->now());
            $this->sessions->save($session);

            return new AgentReply($session->id(), $messages);
        }), asCart: true);
    }

    /**
     * Ends the cart, and the checkout made from it: answered as it was, and not there afterwards.
     *
     * @return Answer
     */
    public function cancelCart(string $id, ?LinkedBuyer $linked = null): array
    {
        $session = $this->cartSession($id, $linked);
        if ($session === null) {
            return $this->noCart();
        }
        // Answered as it was, then ended.
        $answer = $this->reply(new AgentReply($session->id()), asCart: true);

        return $this->transactions->run(function () use ($id, $linked, $answer): array {
            $session = $this->cartSession($id, $linked);
            if ($session === null) {
                return $this->noCart();
            }
            $session->cancel($this->clock->now());
            if (!$session->isClaimed()) {
                $this->clearing->clearVisitors($session->cartToken());
            }
            $this->sessions->save($session);

            return $answer;
        });
    }

    /** The session a cart's id names, while there is a cart: not once it was ordered, cancelled or ran out. */
    private function cartSession(string $cartId, ?LinkedBuyer $linked): ?AgentCheckout
    {
        $id = AgentCheckout::idOfCart($cartId);
        $session = $id === null ? null : $this->sessions->find($id);

        return $session === null || $this->over($session) || !self::opens($session, $linked) ? null : $session;
    }

    /** @return Answer UCP answers a cart that is not there as an outcome, not as a missing page */
    private function noCart(): array
    {
        return ['error' => true, 'messages' => [$this->message('error', 'not_found', new Text('There is no such cart: it was ordered, cancelled, or ran out.'), 'unrecoverable')], 'continue_url' => $this->endpoints->shop()];
    }

    /**
     * The session as a cart shows it: its lines and what they come to. What a checkout still lacks (the buyer,
     * an address, the buyer's turn to pay) is no trouble of a cart's.
     *
     * @param Answer $answer the session's
     *
     * @return Answer
     */
    private static function asCart(AgentCheckout $session, array $answer, string $currency): array
    {
        return [
            'id' => $session->cartId(),
            'currency' => $answer['currency'] ?? $currency,
            'line_items' => $answer['line_items'] ?? [],
            'totals' => $answer['totals'] ?? [],
            'messages' => array_values(array_filter(
                \is_array($answer['messages'] ?? null) ? $answer['messages'] : [],
                static fn(mixed $message): bool => \is_array($message) && !\in_array($message['code'] ?? null, ['field_required', 'payment_required'], true),
            )),
            'links' => [],
            'expires_at' => $session->expiresAt()->format(\DATE_ATOM),
        ];
    }

    /** @return Answer reading a session keeps its status and what the agent was shown, so it is a change too */
    public function get(string $id, ?LinkedBuyer $linked = null): array
    {
        return $this->reply(new AgentReply($this->find($id, $linked)->id()));
    }

    /**
     * The currency an open session is priced in, when the agent asked for one the shop offers: the buyer's browser
     * is given it with the cart, so the checkout shows the prices the agent showed.
     */
    public function currencyOf(string $id): ?string
    {
        $session = $this->sessions->find($id);

        return $session === null || $this->over($session) ? null : $session->context()['currency'] ?? null;
    }

    /**
     * The code of the shop's language the buyer reads, when the agent said one the shop has (PLAN 1177): the link
     * that hands the cart over opens the shop's pages in it.
     */
    public function languageOf(string $id): ?string
    {
        $session = $this->sessions->find($id);

        return $session === null || $this->over($session) ? null : $session->context()['language'] ?? null;
    }

    /**
     * The whole session again (PUT): lines, buyer and fulfilment as given; what is left out is no longer set.
     *
     * @param array<mixed> $checkout
     *
     * @return Answer
     */
    public function update(string $id, array $checkout, ?LinkedBuyer $linked = null): array
    {
        // The new lines are checked before the old ones go: a request that is refused leaves the cart as it was.
        $lines = \array_key_exists('line_items', $checkout) ? self::lineItems($checkout) : null;

        // Emptying the cart, filling it again and the session are one change: kept whole, or not at all.
        return $this->replied($this->transactions->run(function () use ($id, $checkout, $linked, $lines): AgentReply {
            $session = $this->find($id, $linked);
            if ($session->isFinal() || $session->status($this->clock->now()) === AgentCheckout::CANCELED) {
                return new AgentReply($session->id(), [$this->message('error', 'checkout_closed', Text::of('The checkout session is %s.', $session->status($this->clock->now())), 'unrecoverable')]);
            }
            if ($session->isClaimed()) {
                return new AgentReply($session->id(), [$this->message('error', 'checkout_closed', new Text('The buyer has this checkout in their account at the shop: it changes there.'), 'requires_buyer_input')]);
            }
            $messages = [];
            $context = $this->context($checkout, $session->context());
            $this->priceFor($context ?? $session->context());
            if ($lines !== null) {
                // Only while the cart is still the agent's: a buyer who logged in with it at that moment has it now.
                if (!$this->clearing->clearVisitors($session->cartToken())) {
                    return new AgentReply($session->id(), [$this->message('error', 'checkout_closed', new Text('The buyer has this checkout in their account at the shop: it changes there.'), 'requires_buyer_input')]);
                }
                [, $messages] = $this->fill($session->cartToken(), $lines);
            }
            [$buyer, $address, $option] = self::details($checkout, $session->buyer(), $session->address(), $session->shippingOption());
            $session->set($buyer, $address, $option, $this->clock->now());
            $session->hinted($context, self::attribution($checkout), $this->clock->now());
            $this->sessions->save($session);

            return new AgentReply($session->id(), $messages);
        }));
    }

    /**
     * No payment handler is declared: the buyer completes it at the shop's checkout. Asking to complete answers
     * where they do; an agent never pays for a person here.
     *
     * @return Answer
     */
    public function complete(string $id, ?LinkedBuyer $linked = null): array
    {
        return $this->reply(new AgentReply($this->find($id, $linked)->id()));
    }

    /** @return Answer */
    public function cancel(string $id, ?LinkedBuyer $linked = null): array
    {
        return $this->replied($this->transactions->run(function () use ($id, $linked): AgentReply {
            $session = $this->find($id, $linked);
            if (!$session->isFinal() && $session->status($this->clock->now()) !== AgentCheckout::CANCELED) {
                $session->cancel($this->clock->now());
                if (!$session->isClaimed()) {
                    // A claimed cart is the buyer's account's: the session ends, what they hold stays theirs, also
                    // when they took it at this very moment (PLAN 1010).
                    $this->clearing->clearVisitors($session->cartToken());
                }
                $this->sessions->save($session);
            }

            return new AgentReply($session->id());
        }));
    }

    /**
     * The cart an open session hands the buyer's browser (its continue_url): null for one that is over or none,
     * and for one a customer claimed, whose cart is their account's (isWithBuyer): their checkout has it.
     */
    public function handover(string $id): ?string
    {
        $session = $this->sessions->find($id);

        return $session === null || $session->isCart() || $this->over($session) || $session->isClaimed() ? null : $session->cartToken();
    }

    /** The buyer opened the session's link and has its cart: counted once for the session. */
    public function handed(string $id): void
    {
        $this->transactions->run(function () use ($id): void {
            $session = $this->sessions->find($id);
            if ($session !== null && $session->handed($this->clock->now())) {
                $this->sessions->save($session);
                $this->counted($session, AgentActivityDay::HANDED);
            }
        });
    }

    /** @param AgentActivityDay::STARTED|AgentActivityDay::HANDED|AgentActivityDay::COMPLETED $what */
    private function counted(AgentCheckout $session, string $what): void
    {
        $platform = parse_url($session->agent(), \PHP_URL_HOST);
        if (\is_string($platform) && $platform !== '') {
            $this->activity->count(strtolower($platform), $what, $this->clock->now());
        }
    }

    /** An open session a customer logged in with: its link opens the checkout, the cart is their account's. */
    public function isWithBuyer(string $id): bool
    {
        $session = $this->sessions->find($id);

        return $session !== null && !$this->over($session) && $session->isClaimed();
    }

    /**
     * What a handed-over cart's checkout starts with: the buyer and address the agent gave.
     *
     * @return array{email: string, billing: array<string, string>}|null the address as the checkout form names its fields
     */
    public function given(int $cartId): ?array
    {
        $session = $this->sessions->forCart($cartId);
        if ($session === null || $this->over($session)) {
            return null;
        }
        $buyer = $session->buyer();
        $billing = [];
        foreach ($session->address() ?? [] as $field => $value) {
            $name = self::ADDRESS[$field] ?? null;
            if ($name !== null) {
                $billing[$name] = $value;
            }
        }
        if (isset($billing['street2'])) {
            $billing['street'] = trim(($billing['street'] ?? '') . ', ' . $billing['street2'], ', ');
            unset($billing['street2']);
        }
        $billing += array_filter(['first_name' => $buyer['first_name'] ?? null, 'last_name' => $buyer['last_name'] ?? null, 'phone' => $buyer['phone_number'] ?? null], is_string(...));
        if ($billing === [] && !isset($buyer['email'])) {
            return null;
        }

        return ['email' => $buyer['email'] ?? '', 'billing' => $billing];
    }

    private function over(AgentCheckout $session): bool
    {
        return \in_array($session->status($this->clock->now()), [AgentCheckout::COMPLETED, AgentCheckout::CANCELED], true);
    }

    /**
     * Sessions a day past their end are forgotten: the cart is the shop's to keep. One that became an order stays
     * as long as the order does, for the order alone: the agent asks how it stands, and is told, long after
     * (PLAN 1019). What it held of the buyer goes all the same.
     */
    public function forgetOld(): int
    {
        $before = $this->clock->now()->sub(new \DateInterval('P1D'));
        $this->transactions->run(function () use ($before): void {
            foreach ($this->sessions->orderedBefore($before, 500) as $session) {
                $session->keepForItsOrder($this->clock->now());
                $this->sessions->save($session);
            }
        });

        return $this->transactions->run(function () use ($before): int {
            $this->activity->forgetBefore($this->clock->now()->modify('-400 days'));

            return $this->sessions->forgetOlderThan($before);
        });
    }

    /** An order deleted takes its sessions along. */
    public function orderDeleted(int $orderId): void
    {
        $this->sessions->forgetOfOrder($orderId);
    }

    /**
     * A customer logged in with a session's cart (CartClaimed): it follows the cart it became. What else that cart
     * holds is the customer's, so the agent goes on seeing the session as it last saw it, until the order.
     */
    public function claimed(int $fromCartId, int $intoCartId): void
    {
        $this->transactions->run(function () use ($fromCartId, $intoCartId): void {
            $session = $this->sessions->forCart($fromCartId);
            if ($session !== null && !$session->isFinal() && !$session->isClaimed()) {
                $session->claim($intoCartId, $this->clock->now());
                $this->sessions->save($session);
            }
        });
    }

    /**
     * The order the buyer placed from a session's cart (CartOrdered). A test order (design 62) ends the session as
     * any does, but is no agent's sale: it is not counted, nor told (PLAN 1153).
     */
    public function ordered(int $cartId, int $orderId): void
    {
        try {
            $test = $this->orders->order($orderId)->test;
        } catch (OrderNotFound) {
            $test = false;
        }
        $platform = $this->transactions->run(function () use ($cartId, $orderId, $test): ?string {
            $session = $this->sessions->forCart($cartId);
            if ($session === null || $session->isFinal()) {
                return null;
            }
            $session->ordered($orderId, $this->clock->now());
            $this->sessions->save($session);
            if ($test) {
                return null;
            }
            $this->counted($session, AgentActivityDay::COMPLETED);
            // The order says which platform prepared it (PLAN 669): the host of the agent's profile.
            $platform = parse_url($session->agent(), \PHP_URL_HOST);
            if (!\is_string($platform) || $platform === '') {
                return null;
            }
            try {
                $this->orders->cameFrom($orderId, OrderSource::AGENT, $platform);
                if ($session->attribution() !== []) {
                    // What the agent says brought the buyer (PLAN 1016), as it sent it: the shop's to read, not proven.
                    $this->orders->note($orderId, 'The agent says what brought the buyer: ' . implode(', ', array_map(static fn(string $name, string $value): string => $name . '=' . $value, array_keys($session->attribution()), $session->attribution())) . '.', false);
                }
            } catch (\InvalidArgumentException|OrderNotFound) {
                // A host not written as a name (an address in brackets), or no such order to write it on: the sale
                // is not lost for it, and the session is the order's all the same.
                return null;
            }

            return $platform;
        });
        if ($platform !== null) {
            // Told once the session is the order's: what listens may tell the agent's platform.
            $this->events->dispatch(new AgentCheckoutCompleted($orderId, $platform));
        }
    }

    /**
     * Whether the request may open the session: one made through a buyer's account link is opened with that
     * link's token only, as it shows what the account holds; any other by whoever knows its id, as before.
     */
    private static function opens(AgentCheckout $session, ?LinkedBuyer $linked): bool
    {
        return $session->linkId() === null || $session->linkId() === $linked?->linkId;
    }

    /**
     * Who reads the session's cart: the customer it is linked for, so their prices and tax hold, while the cart
     * the session made is the one that reader holds. The cart stays the session's own, a visitor's: nothing is
     * joined to the cart the customer has open at the shop until they open the agent's link themselves. Changes
     * are made as the visitor for the same reason (fill()).
     */
    private function reader(AgentCheckout $session): CartOwner
    {
        $visitor = new CartOwner($session->cartToken());
        if ($session->customerId() === null) {
            return $visitor;
        }
        $customer = new CartOwner($session->cartToken(), $session->customerId());

        // An emptied visitor's cart reads as the account's own cart: that one is not the agent's to see.
        return $this->carts->contents($customer)?->cartId === $session->shopCartId() ? $customer : $visitor;
    }

    /**
     * What a linked customer's account knows for a new checkout: who they are and where they have things sent,
     * which the request may replace.
     *
     * @return array{array{email?: string, first_name?: string, last_name?: string, phone_number?: string}, array<string, string>|null, null}
     */
    private function known(AgentCheckout $session): array
    {
        $customerId = $session->customerId();
        if ($customerId === null) {
            return [[], null, null];
        }
        try {
            $account = $this->customers->account($customerId);
        } catch (CustomerNotFound) {
            return [[], null, null];
        }
        $buyer = array_filter(['email' => $account->email, 'first_name' => $account->firstName, 'last_name' => $account->lastName], static fn(string $value): bool => $value !== '');
        $saved = $this->customers->savedAddress($customerId);
        $address = $saved === null ? null : self::address([
            'first_name' => $saved->firstName,
            'last_name' => $saved->lastName,
            'street_address' => $saved->street,
            'address_locality' => $saved->city,
            'address_region' => $saved->state,
            'postal_code' => $saved->postcode,
            'address_country' => $saved->country,
            'phone_number' => $saved->phone,
        ]);

        return [$buyer, $address, null];
    }

    private function find(string $id, ?LinkedBuyer $linked): AgentCheckout
    {
        $session = $this->sessions->find($id);

        // A cart is no checkout until one is asked for.
        return $session === null || $session->isCart() || !self::opens($session, $linked) ? throw UcpError::notFound() : $session;
    }

    /**
     * @param array<mixed> $checkout
     *
     * @return list<array{string, int}> item id and quantity
     *
     * @throws UcpError
     */
    private static function lineItems(array $checkout): array
    {
        $items = $checkout['line_items'] ?? null;
        if (!\is_array($items) || $items === [] || \count($items) > 100) {
            throw new UcpError(400, 'invalid_request', 'line_items holds 1 to 100 items, each { item: { id }, quantity }.');
        }
        $lines = [];
        foreach (array_values($items) as $item) {
            $itemId = \is_array($item) && \is_array($item['item'] ?? null) ? ($item['item']['id'] ?? null) : null;
            $quantity = \is_array($item) ? ($item['quantity'] ?? 1) : null;
            if (!\is_string($itemId) || !\is_int($quantity) || $quantity < 1 || $quantity > Cart::MAX_QUANTITY) {
                throw new UcpError(400, 'invalid_request', \sprintf('Each line item is { item: { id }, quantity } with a quantity of 1 to %d.', Cart::MAX_QUANTITY));
            }
            $lines[] = [$itemId, $quantity];
        }

        return $lines;
    }

    /**
     * Puts the lines in the cart as a shopper would; what the shop refuses is a message on that line.
     *
     * @param list<array{string, int}> $lines
     *
     * @return array{?string, list<array<string, string>>} the cart's token (a new cart's, when given none), and the messages
     */
    private function fill(#[\SensitiveParameter] ?string $token, array $lines): array
    {
        $messages = [];
        foreach ($lines as $index => [$itemId, $quantity]) {
            $path = '$.line_items[' . $index . ']';
            if (preg_match(self::ITEM, $itemId, $match) !== 1) {
                $messages[] = $this->message('error', 'item_unavailable', Text::of('"%s" is not an item of this shop.', $itemId), 'recoverable', $path);
                continue;
            }
            $productId = (int) $match[1];
            try {
                $optionIds = [];
                if (isset($match[2])) {
                    $variation = array_values(array_filter($this->catalog->offer($productId)->variations, static fn(OfferedVariation $v): bool => $v->id === (int) $match[2]))[0] ?? null;
                    if ($variation === null) {
                        $messages[] = $this->message('error', 'item_unavailable', Text::of('"%s" is not an item of this shop.', $itemId), 'recoverable', $path);
                        continue;
                    }
                    $optionIds = $variation->optionIds;
                }
                $result = $this->adding->add(new CartOwner($token), new AddToCart($productId, $optionIds, $quantity));
                $token = $result->newToken ?? $token;
            } catch (RuleViolation|NotFound $e) {
                $stock = !$e instanceof NotFound && str_contains($e->errorCode, 'stock');
                // A product that wants a choice made or a question answered (an option, a bundle's parts, a text to
                // print) is the buyer's to order on its page: an agent cannot give those yet, and it is never
                // added without them (PLAN 678).
                $page = $e instanceof InvalidSelection || $e instanceof InvalidFields ? $this->endpoints->product($productId) : null;
                $messages[] = $this->message('error', $stock ? 'out_of_stock' : 'item_unavailable', $page === null ? $e->text : Text::of('%1$s It is ordered with choices an agent cannot make yet: the buyer orders it on its page, %2$s', $e->text, $page), 'recoverable', $path);
            }
        }

        return [$token, $messages];
    }

    /**
     * The buyer and fulfilment the agent sent, over what the session held.
     *
     * @param array<mixed>                                                                           $checkout
     * @param array{email?: string, first_name?: string, last_name?: string, phone_number?: string} $buyer
     * @param array<string, string>|null                                                             $address
     *
     * @return array{array{email?: string, first_name?: string, last_name?: string, phone_number?: string}, array<string, string>|null, string|null}
     */
    private static function details(array $checkout, array $buyer, ?array $address, ?string $option): array
    {
        if (\is_array($checkout['buyer'] ?? null)) {
            $buyer = [];
            foreach (['email' => 254, 'first_name' => 100, 'last_name' => 100, 'phone_number' => 30] as $field => $longest) {
                $value = $checkout['buyer'][$field] ?? null;
                if (\is_string($value) && trim($value) !== '') {
                    $buyer[$field] = mb_substr(trim($value), 0, $longest);
                }
            }
            if (isset($buyer['email']) && filter_var($buyer['email'], \FILTER_VALIDATE_EMAIL) === false) {
                unset($buyer['email']);
            }
        }
        $fulfillment = $checkout['fulfillment'] ?? null;
        $methods = \is_array($fulfillment) && \is_array($fulfillment['methods'] ?? null) ? array_values($fulfillment['methods']) : [];
        $method = $methods[0] ?? null;
        if (\is_array($fulfillment)) {
            $address = null;
            $option = null;
            if (\is_array($method)) {
                $destinations = \is_array($method['destinations'] ?? null) ? array_values($method['destinations']) : [];
                $chosen = $method['selected_destination_id'] ?? null;
                $destination = array_values(array_filter($destinations, static fn(mixed $d): bool => \is_array($d) && ($chosen === null || ($d['id'] ?? null) === $chosen)))[0] ?? null;
                $address = \is_array($destination) ? self::address($destination) : null;
                $groups = \is_array($method['groups'] ?? null) ? array_values($method['groups']) : [];
                $selected = \is_array($groups[0] ?? null) ? ($groups[0]['selected_option_id'] ?? null) : null;
                $option = \is_string($selected) && preg_match('/^[a-z0-9_:.\-]{1,120}$/i', $selected) === 1 ? $selected : null;
            }
        }
        /** @var array{email?: string, first_name?: string, last_name?: string, phone_number?: string} $buyer */
        return [$buyer, $address, $option];
    }

    /**
     * @param array<mixed> $destination
     *
     * @return array<string, string>|null
     */
    private static function address(array $destination): ?array
    {
        $address = [];
        foreach (array_keys(self::ADDRESS) as $field) {
            $value = $destination[$field] ?? null;
            if (\is_string($value) && trim($value) !== '') {
                $address[$field] = mb_substr(trim($value), 0, 200);
            }
        }
        $country = strtoupper($address['address_country'] ?? '');
        if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            return null;
        }
        $address['address_country'] = $country;
        if (isset($address['address_region'])) {
            $address['address_region'] = strtoupper($address['address_region']);
        }

        return $address;
    }

    /**
     * @param AgentReply|Answer $reply what a change left to answer, or its answer when it has no session to show
     *
     * @return Answer
     */
    private function replied(AgentReply|array $reply, bool $asCart = false): array
    {
        return $reply instanceof AgentReply ? $this->reply($reply, $asCart) : $reply;
    }

    /**
     * The session as UCP shows it, once the change that led here is kept: priced first, outside any transaction, as
     * pricing may ask couriers, tax services and extensions (design 79, PLAN 1073); then its status and what the
     * agent was shown are kept.
     *
     * @return Answer
     */
    private function reply(AgentReply $reply, bool $asCart = false): array
    {
        for ($try = 1; ; ++$try) {
            $session = $this->sessions->find($reply->session) ?? throw UcpError::notFound();
            $messages = $reply->messages;
            [$view, $cart] = $this->priced($session, $messages);
            try {
                $answer = $this->transactions->run(fn(): array => $this->answer($session, $view, $cart, $messages));
            } catch (ChangedMeanwhile $changed) {
                // Another request of the agent's showed the session meanwhile: price it again as it is now.
                if ($try < self::REPLY_TRIES) {
                    continue;
                }

                throw $changed;
            }

            return $asCart ? self::asCart($session, $answer, $this->currencies->current()) : $answer;
        }
    }

    /**
     * The session's checkout as the shop prices it, and its cart; none for one whose cart a customer claimed.
     *
     * @param list<array<string, string>> $messages what this change met, and pricing adds to
     *
     * @return array{?CheckoutView, ?CartView}
     */
    private function priced(AgentCheckout $session, array &$messages): array
    {
        if ($session->isClaimed()) {
            return [null, null];
        }
        $owner = $this->reader($session);
        // The agent's hints stand in while no address is given: what is surer replaces them.
        $this->priceFor($session->context());
        $address = $session->address() ?? array_intersect_key($session->context(), ['address_country' => true, 'address_region' => true, 'postal_code' => true]);
        $view = null;
        $status = $session->status($this->clock->now());
        if (!\in_array($status, [AgentCheckout::COMPLETED, AgentCheckout::CANCELED], true)) {
            try {
                $view = $this->checkout->summary($owner, new CheckoutDetails(
                    $address['address_country'] ?? null,
                    self::region($address),
                    $address['address_country'] ?? null,
                    self::region($address),
                    $session->shippingOption(),
                    $address['postal_code'] ?? null,
                    billingPostcode: $address['postal_code'] ?? null,
                    shippingCity: $address['address_locality'] ?? null,
                    billingCity: $address['address_locality'] ?? null,
                ));
            } catch (RuleViolation $e) {
                $messages[] = $this->message('error', 'checkout_unavailable', $e->text, 'recoverable', '$.line_items');
            }
        }

        return [$view, $this->carts->cart($owner)->cart];
    }

    /**
     * The session as UCP shows it, its status worked out from what it holds and how it was priced.
     *
     * @param list<array<string, string>> $messages what this change met
     *
     * @return Answer
     */
    private function answer(AgentCheckout $session, ?CheckoutView $view, ?CartView $cart, array $messages): array
    {
        $now = $this->clock->now();
        if ($session->isClaimed() || $cart === null) {
            return $this->claimedAnswer($session, $messages);
        }
        $status = $session->status($now);
        $currency = $view->currency ?? $cart->currency ?? $this->currencies->current();
        $lines = [];
        foreach ($cart->lines as $index => $line) {
            $lines[] = $this->line($line, $view?->lines[$index] ?? null, $currency);
            if ($line->problem !== null) {
                $messages[] = $this->message($line->problem === CartLineView::CHANGED ? 'warning' : 'error', match ($line->problem) {
                    CartLineView::INSUFFICIENT_STOCK => 'out_of_stock',
                    CartLineView::CHANGED => 'quantity_adjusted',
                    default => 'item_unavailable',
                }, $line->message ?? $line->name, 'recoverable', '$.line_items[' . $index . ']');
            }
        }
        $buyer = $session->buyer();
        if ($status !== AgentCheckout::COMPLETED && $status !== AgentCheckout::CANCELED) {
            $status = $this->status($session, $view, $lines, $messages);
            $session->become($status, $now);
            // What the shop's checkout will ask besides (add-ons' fields, the shop's checkout forms), so the agent
            // can tell the buyer before handing over (PLAN 670): theirs to answer there, and no lack of the session.
            // A cart is not yet anyone's to buy, and is asked nothing.
            foreach ($session->isCart() ? [] : $view->fields ?? [] as $field) {
                $messages[] = $this->message('info', 'buyer_input_required', self::question($field), 'requires_buyer_input');
            }
        }

        $answer = [
            'id' => $session->id(),
            'status' => $status,
            'currency' => $currency,
            'line_items' => $lines,
            'totals' => $view === null ? self::NOTHING : $this->totals($view),
            'messages' => $messages,
            'links' => [],
            'expires_at' => $session->expiresAt()->format(\DATE_ATOM),
        ];
        if ($buyer !== []) {
            $answer['buyer'] = $buyer;
        }
        if ($view !== null && $view->needsShipping) {
            $answer['fulfillment'] = $this->fulfillment($session, $view, $lines, $currency);
        }
        $session->show(array_intersect_key($answer, self::SHOWN));
        $this->sessions->save($session);
        if ($status === AgentCheckout::COMPLETED && $session->orderId() !== null) {
            $answer['order'] = ['id' => (string) $session->orderId(), 'permalink_url' => $this->links->ordersUrl()];
        } elseif ($status !== AgentCheckout::CANCELED) {
            $answer['continue_url'] = $this->endpoints->continueUrl($session->id());
        }

        return $answer;
    }

    /**
     * A session whose cart a customer claimed, as the agent last saw it: the cart is their account's now, and what
     * else it holds is not the agent's to read. It waits for the buyer, who orders at the shop's checkout.
     *
     * @param list<array<string, string>> $messages
     *
     * @return Answer
     */
    private function claimedAnswer(AgentCheckout $session, array $messages): array
    {
        $status = $session->status($this->clock->now());
        $answer = ['id' => $session->id(), 'status' => $status] + ($session->shown() ?? ['currency' => $this->currencies->current(), 'line_items' => [], 'totals' => self::NOTHING]);
        if (!\in_array($status, [AgentCheckout::COMPLETED, AgentCheckout::CANCELED], true)) {
            $answer['status'] = AgentCheckout::REQUIRES_ESCALATION;
            $messages[] = $this->message('error', 'payment_required', new Text('The buyer has this checkout in their account at the shop, where they review and pay.'), 'requires_buyer_input');
        }
        $answer += ['messages' => $messages, 'links' => [], 'expires_at' => $session->expiresAt()->format(\DATE_ATOM)];
        if ($session->buyer() !== []) {
            $answer['buyer'] = $session->buyer();
        }
        if ($status === AgentCheckout::COMPLETED && $session->orderId() !== null) {
            $answer['order'] = ['id' => (string) $session->orderId(), 'permalink_url' => $this->links->ordersUrl()];
        } elseif ($status !== AgentCheckout::CANCELED) {
            $answer['continue_url'] = $this->endpoints->continueUrl($session->id());
        }

        return $answer;
    }

    /**
     * Incomplete while something the API can collect is missing; then the buyer's, at the shop's checkout.
     *
     * @param list<array<string, mixed>>  $lines
     * @param list<array<string, string>> $messages
     */
    private function status(AgentCheckout $session, ?CheckoutView $view, array $lines, array &$messages): string
    {
        $missing = $view === null || $lines === [];
        if (($session->buyer()['email'] ?? null) === null) {
            $messages[] = $this->message('error', 'field_required', new Text('The buyer\'s email is required.'), 'recoverable', '$.buyer.email');
            $missing = true;
        }
        if ($view !== null && $view->needsShipping) {
            if ($session->address() === null) {
                $messages[] = $this->message('error', 'field_required', new Text('Where it ships is required: an address with its country.'), 'recoverable', '$.fulfillment.methods[0].destinations');
                $missing = true;
            } elseif ($session->shippingOption() === null || !\in_array($session->shippingOption(), array_map(static fn(ShippingChoiceView $o): string => $o->id, $view->shippingOptions), true)) {
                $messages[] = $this->message('error', 'field_required', new Text($view->shippingOptions === [] ? 'The shop does not ship there.' : 'Choose one of the ways to ship.'), 'recoverable', '$.fulfillment.methods[0].groups[0].selected_option_id');
                $missing = true;
            }
        }
        foreach ($messages as $message) {
            $missing = $missing || ($message['type'] === 'error' && $message['severity'] === 'recoverable');
        }
        if ($missing) {
            return AgentCheckout::INCOMPLETE;
        }
        $messages[] = $this->message('error', 'payment_required', new Text('The buyer pays at the shop\'s checkout: open continue_url for them to review and pay.'), 'requires_buyer_input');

        return AgentCheckout::REQUIRES_ESCALATION;
    }

    /**
     * The agent's hints of the buyer (UCP's context), over those the session has: the currency they prefer, kept
     * only when the shop offers it, the language they read, and where they are, for an estimate before an address is given. Each is taken
     * as written or not at all; a hint the request leaves out stays.
     *
     * @param array<mixed>                                                                                      $checkout
     * @param array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string} $had
     *
     * @return array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string}|null null when the request gives no context
     */
    private function context(array $checkout, array $had): ?array
    {
        $given = $checkout['context'] ?? null;
        if (!\is_array($given)) {
            return null;
        }
        $context = $had;
        $currency = \is_string($given['currency'] ?? null) ? strtoupper($given['currency']) : '';
        if (Currency::isCode($currency) && $this->currencies->isOffered($currency)) {
            $context['currency'] = $currency;
        }
        // The shop's language the buyer reads (PLAN 1177), as UcpService found it among the shop's: kept for the
        // link that hands the cart over, which opens the shop in it.
        $language = \is_string($given['language'] ?? null) ? $given['language'] : '';
        if (preg_match('/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{1,8}){0,2}$/D', $language) === 1) {
            $context['language'] = $language;
        }
        $country = \is_string($given['address_country'] ?? null) ? strtoupper($given['address_country']) : '';
        if (preg_match('/^[A-Z]{2}$/D', $country) === 1) {
            $context['address_country'] = $country;
            unset($context['address_region'], $context['postal_code']);
            $region = \is_string($given['address_region'] ?? null) ? strtoupper($given['address_region']) : '';
            if (preg_match('/^[A-Z0-9]{1,3}$/D', $region) === 1) {
                $context['address_region'] = $region;
            }
            $postcode = \is_string($given['postal_code'] ?? null) ? trim($given['postal_code']) : '';
            if (preg_match('/^[A-Za-z0-9 -]{1,12}$/D', $postcode) === 1) {
                $context['postal_code'] = $postcode;
            }
        }

        return $context;
    }

    /**
     * What the agent says brought the buyer (UCP's attribution): names and text values, as many and as long as a
     * link's parameters are; what is written otherwise is left out.
     *
     * @param array<mixed> $checkout
     *
     * @return array<string, string>|null null when the request gives none
     */
    private static function attribution(array $checkout): ?array
    {
        $given = $checkout['attribution'] ?? null;
        if (!\is_array($given)) {
            return null;
        }
        $attribution = [];
        foreach ($given as $name => $value) {
            if (\count($attribution) < 20 && \is_string($name) && \is_string($value) && preg_match('/^[A-Za-z0-9_.-]{1,40}$/D', $name) === 1 && preg_match('/^[A-Za-z0-9_.~:\/+@ -]{1,200}$/D', $value) === 1) {
                $attribution[$name] = $value;
            }
        }

        return $attribution;
    }

    /**
     * Prices this request in the currency the agent said the buyer prefers, while the shop still offers it.
     *
     * @param array{currency?: string, language?: string, address_country?: string, address_region?: string, postal_code?: string} $context
     */
    private function priceFor(array $context): void
    {
        if (isset($context['currency'])) {
            $this->currencies->preferFor($context['currency']);
        }
    }

    /**
     * @param array<string, string>|null $address
     */
    private static function region(?array $address): ?string
    {
        $region = $address['address_region'] ?? null;

        return $region !== null && preg_match('/^[A-Z0-9]{1,3}$/', $region) === 1 ? $region : null;
    }

    /** @return array<string, mixed> */
    private function line(CartLineView $line, ?\OrillaCart\Checkout\Application\Dto\CheckoutLineView $priced, string $currency): array
    {
        $total = MinorUnits::of(Money::of($priced->total ?? $line->total), $currency);

        return [
            'id' => 'li_' . $line->id,
            'item' => ['id' => 'prod_' . $line->productId . ($line->variationId === null ? '' : '_var_' . $line->variationId), 'title' => $line->name, 'price' => MinorUnits::of(Money::of($priced->unitPrice ?? $line->unitPrice), $currency)],
            'quantity' => $line->quantity,
            'totals' => [['type' => 'subtotal', 'amount' => $total], ['type' => 'total', 'amount' => $total]],
        ];
    }

    /** @return list<array{type: string, amount: int}> */
    private function totals(CheckoutView $view): array
    {
        $tax = Money::of($view->itemsTax)->add(Money::of($view->shippingTax))->add(Money::of($view->feesTax));
        $fees = Money::zero();
        foreach ($view->fees as $fee) {
            $fees = $fees->add(Money::of($fee->amount));
        }
        foreach ($view->paymentFees as $gateway => $fee) {
            if ($gateway === $view->paymentMethod) {
                $fees = $fees->add(Money::of($fee));
            }
        }
        $totals = [['type' => 'subtotal', 'amount' => MinorUnits::of(Money::of($view->subtotal), $view->currency)]];
        if (!Money::of($view->discount)->isZero()) {
            $totals[] = ['type' => 'discount', 'amount' => MinorUnits::of(Money::of($view->discount), $view->currency)];
        }
        if ($view->needsShipping) {
            $totals[] = ['type' => 'fulfillment', 'amount' => MinorUnits::of(Money::of($view->shipping), $view->currency)];
        }
        if (!$fees->isZero()) {
            $totals[] = ['type' => 'fee', 'amount' => MinorUnits::of($fees, $view->currency)];
        }
        $totals[] = ['type' => 'tax', 'amount' => MinorUnits::of($tax, $view->currency)];
        $totals[] = ['type' => 'total', 'amount' => MinorUnits::of(Money::of($view->total), $view->currency)];

        return $totals;
    }

    /**
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, mixed>
     */
    private function fulfillment(AgentCheckout $session, CheckoutView $view, array $lines, string $currency): array
    {
        $ids = array_column($lines, 'id');
        $address = $session->address();
        $method = ['id' => 'shipping', 'type' => 'shipping', 'line_item_ids' => $ids, 'destinations' => $address === null ? [] : [['id' => 'dest_1'] + $address]];
        if ($address !== null) {
            $method['selected_destination_id'] = 'dest_1';
        }
        // The ways to ship: to the address given, or, before one is, to the country the agent said the buyer is
        // in, as an estimate the address then replaces.
        if ($address !== null || isset($session->context()['address_country'])) {
            $group = [
                'id' => 'group_1',
                'line_item_ids' => $ids,
                'options' => array_map(fn(ShippingChoiceView $o): array => ['id' => $o->id, 'title' => $o->name, 'description' => $o->carrier, 'totals' => [['type' => 'total', 'amount' => MinorUnits::of(Money::of($o->total), $currency)]]], $view->shippingOptions),
            ];
            if ($session->shippingOption() !== null) {
                $group['selected_option_id'] = $session->shippingOption();
            }
            $method['groups'] = [$group];
        }

        return ['methods' => [$method]];
    }

    /** A question of the shop's checkout in words: what it asks, whether it must be answered, what may be chosen. */
    private static function question(AskedField $field): Text
    {
        $choices = array_map(static fn(array $choice): string => $choice['label'], \array_slice($field->choices, 0, 20));
        $what = $field->label . ($field->help === '' ? '' : ' (' . $field->help . ')');
        if ($choices !== []) {
            $what = Text::of('%1$s. One of: %2$s', $what, implode(', ', $choices));
        }

        return $field->required
            ? Text::of('At the shop\'s checkout the buyer is also asked (required): %s', $what)
            : Text::of('At the shop\'s checkout the buyer is also asked (optional): %s', $what);
    }

    /**
     * A message of UCP's, in the language the request is answered in (PLAN 1017): the shop's words translated,
     * text of the shop's own (a line's name, the problem a cart found) as it is.
     *
     * @return array<string, string>
     */
    private function message(string $type, string $code, Text|string $content, string $severity, ?string $path = null): array
    {
        return ['type' => $type, 'code' => $code, 'content' => $content instanceof Text ? $this->translations->text($content) : $content, 'severity' => $severity] + ($path === null ? [] : ['path' => $path]);
    }
}
