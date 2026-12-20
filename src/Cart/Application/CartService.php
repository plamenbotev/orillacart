<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Cart\Application\Dto\ChangeQuantity;
use OrillaCart\Cart\Application\Dto\CheckoutContact;
use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartLine;
use OrillaCart\Cart\Domain\CartLineNotFound;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Cart\Domain\ChargeLine;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\Event\CartClaimed;
use OrillaCart\Cart\Domain\Event\CartItemAdded;
use OrillaCart\Cart\Domain\Event\CartItemChanged;
use OrillaCart\Cart\Domain\Event\CartItemRemoved;
use OrillaCart\Cart\Domain\Event\CartOrdered;
use OrillaCart\Cart\Domain\Event\LeftCartOrdered;
use OrillaCart\Cart\Domain\GivenItem;
use OrillaCart\Cart\Domain\GivenLine;
use OrillaCart\Cart\Domain\ProductLine;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Domain\InvalidSelection;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductNotFound;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\Cart\KeptCharge;
use OrillaCart\Extension\Cart\KeptItem;
use OrillaCart\Forms\Application\Dto\GivenAnswer;
use OrillaCart\Forms\Application\FieldAnswers;
use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Forms\Application\ShopForms;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\EmailAddress;
use OrillaCart\Shared\Domain\InvalidFields;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * The customer's cart: filling it, and showing it at the catalog's current prices. Stock is checked when
 * items are added, and again when the order is placed; the cart itself holds none.
 */
final readonly class CartService
{
    /** Why a line whose answers no longer hold cannot be ordered. */
    public const string CHANGED = 'Its choices changed: remove it and add it again.';
    /** What a cart is told when a cart rule the shop cannot do without failed to check it. */
    public const string UNCHECKED = 'Your cart cannot be checked right now. Try again in a moment.';

    /** Carts nobody changed for this long are deleted. */
    public const string KEEP_FOR = 'P30D';

    /** KEEP_FOR in seconds: how long the browser keeps the cart's cookie. */
    public static function keepSeconds(): int
    {
        return new \DateTimeImmutable('@0')->add(new \DateInterval(self::KEEP_FOR))->getTimestamp();
    }

    public function __construct(
        private CartRepository $carts,
        private AbandonedCartRepository $abandoned,
        private ProductQuotes $quotes,
        private ClockInterface $clock,
        private SettingsService $settings,
        private InstalledExtensions $extensions,
        private EventDispatcherInterface $events,
        private LoggerInterface $logger,
        private Currencies $currencies,
        private ShopForms $forms,
        private ProductContent $content,
        private FormUploads $uploads,
        private ProductTranslations $translations,
        private CartViews $views,
        private Transactions $transactions,
    ) {}

    /**
     * The owner's cart as it is: reading it changes nothing (a visitor's cart a customer logged in with is claimed by
     * claim() or the first change, not here). Such a cart is priced and checked for the customer reading it.
     */
    public function cart(CartOwner $owner): CartResult
    {
        $cart = $this->held($owner);

        return new CartResult($cart === null ? CartView::empty() : $this->views->view($cart, $owner->customerId), null);
    }

    /**
     * Makes the visitor's cart in the browser the logged-in customer's, joined with what their account's cart held,
     * under a new token. The storefront asks once, on the first page after logging in; any change asks too, and so
     * does checkout before it changes the cart's codes or places its order (a customer who logged in without
     * opening a page). A browser left with the old token still reaches the cart, by its customer.
     *
     * @return string|null the token for the browser; null when there was nothing to claim
     */
    public function claim(CartOwner $owner): ?string
    {
        return $this->find($owner)[1];
    }

    /**
     * For work that reads the cart and then changes it by what it read (checkout's codes), inside that work's
     * transaction: the cart is claimed as claim() does and its lock is held from here, so what is read next is what
     * the change starts from, and a second change to the same cart waits for this one.
     *
     * @return string|null the token for the browser, as claim() gives it
     */
    public function hold(CartOwner $owner): ?string
    {
        return $this->locked($owner)[1];
    }

    /**
     * Whether claim() would join the browser's cart with one the customer's account holds: what they read as their
     * cart (the browser's) is then not all an order placed after claiming would hold.
     */
    public function claimJoins(CartOwner $owner): bool
    {
        $cart = $this->held($owner);
        if ($cart === null || $owner->customerId === null || $cart->customerId() !== null) {
            return false;
        }
        $account = $this->carts->findByCustomer($owner->customerId);

        return $account !== null && $account->id() !== $cart->id() && !$account->isEmpty();
    }

    /**
     * Whether the product is put in a cart only with choices made or questions answered (PLAN 1021): an option
     * that is no variation, a bundle's parts, a form's required question. Asked as add() asks, of a product added
     * with none (as the variation of these options, for one sold in variations), and nothing is changed.
     *
     * @param list<int> $optionIds
     *
     * @throws ProductNotFound
     */
    public function wantsChoices(int $productId, array $optionIds = []): bool
    {
        try {
            $this->asked(new AddToCart($this->translations->original($productId), $optionIds));
        } catch (InvalidSelection|InvalidFields) {
            return true;
        }

        return false;
    }

    /**
     * The answers to the product's forms and its price with the choices made: what add() checks before the cart
     * changes. Only the questions the product's forms ask are read; files by the token their sender was given.
     *
     * @return array{list<GivenAnswer>, ItemQuote}
     *
     * @throws ProductNotFound
     * @throws InvalidSelection
     * @throws InvalidFields
     */
    private function asked(AddToCart $command): array
    {
        $answers = $this->forms->productAnswers($command->productId, $this->content->termIds($command->productId)['categories'], $command->personalisation);

        return [$answers, $this->quotes->quote(new QuoteRequest($command->productId, $command->optionIds, bundleChoices: $command->bundleChoices, extra: (string) FieldAnswers::price($answers)))];
    }

    /**
     * @throws ProductNotFound
     * @throws InvalidSelection   for options the product does not offer, or required ones missing
     * @throws CartRuleViolation  for a product not for sale, more than the stock allows, an add-on's cart rule, or a
     *                            shop that only shows its catalog
     */
    public function add(CartOwner $owner, AddToCart $command): CartResult
    {
        if ($this->settings->current()->catalogOnly) {
            throw new CartRuleViolation('The shop does not take orders online.', 'orillacart_catalog_only');
        }
        // Added from a translation's page, the line is its original's: the product (design 51).
        $command = new AddToCart(
            productId: $this->translations->original($command->productId),
            optionIds: $command->optionIds,
            quantity: $command->quantity,
            bundleChoices: $command->bundleChoices,
            personalisation: $command->personalisation,
        );
        [$answers, $quote] = $this->asked($command);
        $values = FieldAnswers::values($answers);
        if (!$quote->forSale) {
            throw new CartRuleViolation('%s is not for sale right now.', 'orillacart_not_for_sale', values: [$quote->name]);
        }

        [$cart, $newToken] = $this->change(function (\Closure $tell) use ($owner, $command, $answers, $values, $quote): array {
            [$cart, $newToken] = $this->locked($owner);
            // Checked before the cart changes, so a refused change is never saved by whatever saves later.
            $existing = $cart?->lineFor($command->productId, $command->optionIds, $command->bundleChoices, $values);
            $files = FieldAnswers::uploadIds($answers);
            if ($files !== [] && $existing === null && self::files($cart) + \count($files) > FormUploads::MAX_HELD) {
                throw new CartRuleViolation('A cart holds up to %d files sent with its items.', 'orillacart_cart_files', values: [FormUploads::MAX_HELD]);
            }
            $quantity = ($existing?->quantity() ?? 0) + $command->quantity;
            self::checkStock($quote, $quantity);
            $this->checkRules($cart, $owner->customerId, $existing, $quantity, $command->productId, $command->optionIds, $command->bundleChoices, (string) FieldAnswers::price($answers));
            if ($cart === null) {
                $newToken = self::token();
                $cart = new Cart($newToken, $owner->customerId, $this->clock->now());
            }
            $cart->add($command->productId, $command->optionIds, $command->quantity, $this->clock->now(), $command->bundleChoices, $values);
            $this->keepAddOns($cart);
            $this->carts->save($cart);
            // Files in a cart last as long as it does.
            $this->uploads->hold($files);
            $tell(new CartItemAdded($quote->productId, $quote->variationId, $command->quantity, $cart->customerId()));
            $tell(new CartChanged($cart->id(), $cart->customerId()));

            return [$cart, $newToken];
        });

        return new CartResult($this->views->view($cart), $newToken);
    }

    /**
     * @throws CartLineNotFound
     * @throws CartRuleViolation for more than the stock allows, or an add-on's cart rule
     */
    public function changeQuantity(CartOwner $owner, int $lineId, ChangeQuantity $command): CartResult
    {
        [$cart, $newToken] = $this->change(function (\Closure $tell) use ($owner, $lineId, $command): array {
            [$cart, $newToken] = $this->locked($owner);
            if ($cart === null) {
                throw new CartLineNotFound($lineId);
            }
            $line = $cart->line($lineId);
            $previous = $line->quantity();
            $variationId = $this->variationOf($line);
            if ($command->quantity === 0) {
                $cart->remove($lineId, $this->clock->now());
                $this->keepAddOns($cart);
                $event = new CartItemRemoved($line->productId(), $variationId, $previous, $cart->customerId());
            } else {
                if ($command->quantity > $previous) {
                    self::checkStock($this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), bundleChoices: $line->bundleChoices())), $command->quantity);
                    $this->checkRules($cart, $cart->customerId(), $line, $command->quantity, $line->productId(), $line->optionIds(), $line->bundleChoices(), (string) FieldAnswers::price($this->views->answersOf($line) ?? []));
                }
                $cart->changeQuantity($lineId, $command->quantity, $this->clock->now());
                $this->keepAddOns($cart);
                $event = new CartItemChanged($line->productId(), $variationId, $command->quantity, $previous, $cart->customerId());
            }
            $this->carts->save($cart);
            if ($command->quantity !== $previous) {
                $tell($event);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }

            return [$cart, $newToken];
        });

        return new CartResult($this->views->view($cart), $newToken);
    }

    /**
     * @throws CartLineNotFound
     */
    public function remove(CartOwner $owner, int $lineId): CartResult
    {
        return $this->changeQuantity($owner, $lineId, new ChangeQuantity(0));
    }

    /**
     * What the cart holds, for checkout; null for no cart or an empty one.
     */
    public function contents(CartOwner $owner): ?CartContents
    {
        $cart = $this->held($owner);

        return $cart === null ? null : $this->views->contents($cart, $owner->customerId);
    }

    /**
     * What the cart holds, by its id; null for no cart or an empty one.
     */
    public function contentsById(int $cartId): ?CartContents
    {
        // Locked in a transaction, where what is read is changed next (the items discounts give, PLAN 1127).
        $cart = $this->carts->find($cartId, $this->transactions->isOpen());

        return $cart === null ? null : $this->views->contents($cart);
    }

    /**
     * Keeps the items discounts give in the cart in step with what they give now (Cart::keepGiven()).
     *
     * @param list<GivenItem> $items
     *
     * @return bool whether the cart changed
     */
    public function keepGiven(int $cartId, array $items): bool
    {
        return $this->change(function () use ($cartId, $items): bool {
            $cart = $this->carts->find($cartId, true);
            if ($cart === null || !$cart->keepGiven($items, $this->clock->now())) {
                return false;
            }
            $this->carts->save($cart);

            return true;
        });
    }

    /**
     * The shopper wants the items a discount gives after all, having removed them: they are given again.
     */
    public function restoreGiven(CartOwner $owner, string $code): CartResult
    {
        [$cart, $newToken] = $this->change(function (\Closure $tell) use ($owner, $code): array {
            [$cart, $newToken] = $this->locked($owner);
            if ($cart !== null) {
                $cart->undecline($code, $this->clock->now());
                $this->keepAddOns($cart);
                $this->carts->save($cart);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }

            return [$cart, $newToken];
        });

        return $cart === null ? new CartResult(CartView::empty(), null) : new CartResult($this->views->view($cart), $newToken);
    }

    /**
     * Keeps the gift card codes the customer entered, and whether they pay with their store credit.
     *
     * @param list<string> $codes
     */
    public function useGiftCards(int $cartId, array $codes, bool $storeCredit): void
    {
        $this->change(function () use ($cartId, $codes, $storeCredit): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $cart->useGiftCards($codes, $this->clock->now());
                $cart->useStoreCredit($storeCredit, $this->clock->now());
                $this->carts->save($cart);
            }
        });
    }

    /**
     * Keeps the coupon codes checkout accepted for the cart.
     *
     * @param list<string> $codes
     */
    public function useCoupons(int $cartId, array $codes): void
    {
        $this->change(function (\Closure $tell) use ($cartId, $codes): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $cart->useCoupons($codes, $this->clock->now());
                $this->carts->save($cart);
                $tell(new CartChanged($cart->id(), $cart->customerId()));
            }
        });
    }

    /**
     * Empties the cart an order was placed from. A cart left at checkout before is linked to the order, and counts recovered once it is paid.
     *
     * @param string|null $orderTotal    what the order costs, for the report
     * @param string|null $orderCurrency the order's currency; the report counts in the shop's
     */
    public function clear(int $cartId, ?int $orderId = null, ?string $orderTotal = null, ?string $orderCurrency = null): void
    {
        $this->change(function (\Closure $tell) use ($cartId, $orderId, $orderTotal, $orderCurrency): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart === null) {
                return;
            }
            $abandonedId = $cart->abandonedId();
            $left = $abandonedId === null || $orderId === null ? null : $this->abandoned->find($abandonedId);
            if ($left !== null && $orderId !== null && !$left->isOrdered()) {
                // The abandoned cart was kept in the shop's currency: an order in another is counted back in it.
                $total = Money::of($orderTotal ?? '0');
                $left->ordered($orderId, ($orderCurrency === null ? $total : $this->currencies->back($total, $orderCurrency))->toFixed());
                $this->abandoned->save($left);
                $tell(new LeftCartOrdered($orderId));
            }
            $cart->clear($this->clock->now());
            $this->carts->save($cart);
        });
    }

    /**
     * Empties a visitor's cart, found by its token, only while it is still the visitor's: under its lock, still
     * keyed by that token and in no account. One a customer took when they logged in (theirs, under a new token)
     * stays as it is, so whoever filled it for them (a shopper's agent) no longer changes it (PLAN 1010). False when
     * it was not the visitor's to empty.
     */
    public function clearVisitors(#[\SensitiveParameter] string $token): bool
    {
        return (bool) $this->change(function () use ($token): bool {
            // Found by its token under its lock, the first read of it in the change (PLAN 1127).
            $cart = $this->carts->findByToken($token, true);
            if ($cart === null || $cart->customerId() !== null || !$cart->isKeyedBy($token)) {
                return false;
            }
            $cart->clear($this->clock->now());
            $this->carts->save($cart);

            return true;
        });
    }

    /**
     * The customer is at checkout with the cart: their email, and whether they ask to be reminded of the cart.
     *
     * @param (\Closure(string): bool)|null $mayRemind asked once a cart, when it asks for the first time to be
     *                                                reminded at an address (not again as the page sends the same
     *                                                answer), whether the address may be reminded of one more cart;
     *                                                no, and the cart keeps no reminder
     *
     * @return string|null a new token for the browser, when it has to be given one
     */
    public function atCheckout(CartOwner $owner, CheckoutContact $contact, ?string $locale, ?\Closure $mayRemind = null): ?string
    {
        return $this->change(function () use ($owner, $contact, $locale, $mayRemind): ?string {
            [$cart, $newToken] = $this->locked($owner);
            if ($cart === null) {
                return null;
            }
            $email = $contact->email === null || trim($contact->email) === '' ? null : strtolower(trim($contact->email));
            $remind = $contact->remind && $email !== null;
            $already = $cart->remind() && $cart->contactEmail() !== null && $email !== null && EmailAddress::key($cart->contactEmail()) === EmailAddress::key($email);
            if ($remind && !$already && $mayRemind !== null && !$mayRemind($email)) {
                $remind = false;
            }
            $cart->atCheckout($email, $remind, $locale, $this->clock->now());
            $this->carts->save($cart);

            return $newToken;
        });
    }

    /**
     * The visitor's cart a reminder's link brings back, to this browser, once they confirmed it (a mail scanner
     * opening the link brings nothing back): a cart of a customer's account is theirs to log in to instead. A
     * browser that holds a filled cart keeps it, and what the reminded cart held joins it, as far as it has room;
     * an empty one is replaced. The link works once either way.
     *
     * @param CartOwner|null $browser the cart this browser holds, if any
     *
     * @return string|null the token for the browser; null for no such cart
     */
    public function recover(#[\SensitiveParameter] string $token, ?CartOwner $browser = null): ?string
    {
        return $this->change(function (\Closure $tell) use ($token, $browser): ?string {
            // Under their locks, the reminded cart first: the link works once, whoever opens it twice at once.
            $cart = $this->carts->findByRecoverToken($token, true);
            if ($cart === null || !$cart->hasRecoverToken($token) || $cart->customerId() !== null) {
                return null;
            }
            $held = $browser === null || $browser->token === null || $browser->token === '' ? null : $this->carts->findByToken($browser->token, true);
            $newToken = self::token();
            if ($held === null || $held->id() === $cart->id() || $held->isEmpty() || $held->customerId() !== null && $held->customerId() !== $browser->customerId) {
                $cart->recovered($newToken);
                $this->carts->save($cart);

                return $newToken;
            }
            $held->takeFrom($cart, $this->clock->now(), FormUploads::MAX_HELD);
            // The reminded cart lives on in this one: ordered, it counts as won back.
            $abandonedId = $cart->abandonedId();
            if ($held->abandonedId() === null && $abandonedId !== null) {
                $held->abandon($abandonedId);
            }
            $held->rekey($newToken);
            $this->keepAddOns($held);
            $this->carts->remove($cart);
            $this->carts->save($held);
            $this->uploads->holdNamed($held->fileHashes());
            $tell(new CartChanged($held->id(), $held->customerId()));

            return $newToken;
        });
    }

    /**
     * Joins a visitor's cart that was prepared for the shopper (by their AI agent) to the filled cart this browser
     * holds, as a reminder's link does (recover()): the browser keeps its cart and its token, what the prepared
     * cart held is added as far as there is room, and the prepared cart is gone. What followed it (the agent's
     * checkout session) follows the browser's cart from then on (CartClaimed).
     *
     * @return bool false when the browser holds no filled cart of its own, or the prepared cart is gone or an
     *              account's: nothing changed, and the prepared cart is the browser's to take as it is
     */
    public function joinTo(#[\SensitiveParameter] string $token, CartOwner $browser): bool
    {
        return $this->change(function (\Closure $tell) use ($token, $browser): bool {
            // Under their locks, the prepared cart first, as recover() takes the reminded one.
            $cart = $this->carts->findByToken($token, true);
            if ($cart === null || $cart->customerId() !== null) {
                return false;
            }
            $held = $browser->token === null || $browser->token === '' ? null : $this->carts->findByToken($browser->token, true);
            if ($held === null || $held->id() === $cart->id() || $held->isEmpty() || $held->customerId() !== null && $held->customerId() !== $browser->customerId) {
                return false;
            }
            $from = $cart->id();
            $held->takeFrom($cart, $this->clock->now(), FormUploads::MAX_HELD);
            $this->keepAddOns($held);
            $this->carts->remove($cart);
            $this->carts->save($held);
            $this->uploads->holdNamed($held->fileHashes());
            $tell(new CartChanged($held->id(), $held->customerId()));
            $tell(new CartClaimed($from, $held->id(), $held->customerId()));

            return true;
        });
    }

    /** Puts a coupon code a reminder offered in the owner's cart; checkout decides whether it holds. */
    public function offerCoupon(CartOwner $owner, string $code): ?string
    {
        return $this->change(function () use ($owner, $code): ?string {
            [$cart, $newToken] = $this->locked($owner);
            if ($cart === null || trim($code) === '') {
                return $newToken;
            }
            $cart->useCoupons([...$cart->coupons(), trim($code)], $this->clock->now());
            $this->carts->save($cart);

            return $newToken;
        });
    }

    /** A cart as the customer would see it now; null for one that is gone. */
    public function viewOf(int $cartId): ?CartView
    {
        $cart = $this->carts->find($cartId);

        return $cart === null ? null : $this->views->view($cart);
    }

    /**
     * Locks the cart for placing an order from it, in the placement's transaction, and tells which order is
     * already being placed from it: a second submit of the same checkout waits here for the first, then
     * learns of its order instead of placing another.
     *
     * @param string|null $fingerprint the cart as checkout read it (CartContents::$fingerprint); the order is placed
     *                                 from that cart only, not from one emptied (by the order placed from it) or
     *                                 changed since
     *
     * @throws CartRuleViolation for a cart that is gone, emptied or changed since it was read
     */
    public function lockForOrder(int $cartId, ?string $fingerprint = null): ?int
    {
        $cart = $this->carts->find($cartId, true) ?? throw new CartRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        $placing = $cart->orderBeingPlaced($this->clock->now());
        if ($placing !== null) {
            return $placing;
        }
        if ($cart->isEmpty()) {
            throw new CartRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        }
        if ($fingerprint !== null && $cart->fingerprint() !== $fingerprint) {
            throw new CartRuleViolation('The cart changed while the order was being placed. Review it and try again.', 'orillacart_cart_changed');
        }

        return null;
    }

    /**
     * The order was saved from the cart, in the transaction that locked it; its payment is about to start. The mark
     * and what follows the cart (CartOrdered) are kept in that transaction, or in one of their own.
     */
    public function placing(int $cartId, int $orderId): void
    {
        $this->transactions->run(function () use ($cartId, $orderId): void {
            $cart = $this->carts->find($cartId);
            if ($cart !== null) {
                $cart->placing($orderId, $this->clock->now());
                $this->carts->save($cart);
                $this->events->dispatch(new CartOrdered($cartId, $orderId));
            }
        });
    }

    /** The order's payment could not start: the customer has the cart as it was, the files its lines name too. */
    public function notPlacing(int $cartId): void
    {
        $this->change(function () use ($cartId): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart !== null) {
                $orderId = $cart->placingOrderId();
                if ($orderId !== null) {
                    // The cancelled order took them; ordered again, they would be refused as another order's.
                    $this->uploads->giveBack($orderId, $cart->fileHashes());
                }
                $cart->notPlacing();
                $this->carts->save($cart);
            }
        });
    }

    /**
     * @return int how many carts were deleted
     */
    public function forgetAbandoned(): int
    {
        // A change, in a transaction as every change is (design 79).
        return $this->transactions->run(fn(): int => $this->carts->removeUnchangedSince($this->clock->now()->sub(new \DateInterval(self::KEEP_FOR))));
    }

    /**
     * A visitor with a cart logged in: the cart becomes theirs, joined with what their account's cart held, under
     * a new token, so whoever knew the visitor's cookie does not reach the account's cart.
     *
     * Two requests may ask at once (the pages a browser opens together after logging in): the database lets one take
     * the cart (CartRepository::takeUnowned()), and the other finds it the customer's, so nothing is joined twice.
     *
     * @return array{?Cart, ?string}
     */
    private function loggedIn(Cart $visitors, int $customerId): array
    {
        $now = $this->clock->now();
        $from = $visitors->id();
        // Read before the cart is taken: once it is the customer's, it may be the one found here.
        $accountId = $this->carts->findByCustomer($customerId, $this->transactions->isOpen())?->id();
        // One transaction: a second request that asks meanwhile waits at takeUnowned() for the row this one took,
        // and then finds the cart joined, never half of it.
        $claimed = $this->transactions->run(function () use ($visitors, $from, $accountId, $customerId, $now): ?array {
            if (!$this->carts->takeUnowned($from, $customerId)) {
                return null;
            }
            // The visitor's cart as it is under the lock just taken, not the copy read before it (PLAN 1127).
            $visitors = $this->carts->find($from, true) ?? $visitors;
            // Under its lock, as it is now: another device may have changed it since it was read.
            $cart = $accountId === null || $accountId === $from ? null : $this->carts->find($accountId, true);
            if ($cart !== null) {
                // Within the files a cart holds: a line whose files would pass the limit stays out, as adding it would.
                $cart->takeFrom($visitors, $now, FormUploads::MAX_HELD);
                $this->carts->remove($visitors);
            } else {
                $cart = $visitors;
                $cart->belongTo($customerId);
            }
            $token = self::token();
            $cart->rekey($token);
            $this->keepAddOns($cart);
            $this->carts->save($cart);

            return [$cart, $token];
        });
        if ($claimed === null) {
            // Another request took it (or it is gone): the customer's cart as that request left it, read anew, since
            // what this request loaded before is older than the row.
            $id = $this->carts->findByCustomer($customerId)?->id();

            return [$id === null ? null : $this->transactions->run(fn(): ?Cart => $this->carts->find($id, true)), null];
        }
        [$cart, $token] = $claimed;
        // The files it names last as long as the cart does from now.
        $this->uploads->holdNamed($cart->fileHashes());
        $this->events->dispatch(new CartChanged($cart->id(), $cart->customerId()));
        $this->events->dispatch(new CartClaimed($from, $cart->id(), $customerId));

        return [$cart, $token];
    }

    /**
     * One change to carts, whole or not at all (PLAN 732): the work runs in one transaction, changes a cart it read
     * under its lock (locked(), lockedCart(), CartRepository::find() with a lock), and names the events to tell of,
     * which are told once the change is saved. Tried once more when the database gave up on it for other work that
     * held the same rows, so the work reads everything it changes itself.
     *
     * @template T
     *
     * @param \Closure(\Closure(object): void): T $work
     *
     * @return T
     */
    private function change(\Closure $work): mixed
    {
        $events = [];
        $result = $this->transactions->runRetrying(static function () use ($work, &$events): mixed {
            $events = [];

            return $work(static function (object $event) use (&$events): void {
                $events[] = $event;
            });
        });
        foreach ($events as $event) {
            $this->events->dispatch($event);
        }

        return $result;
    }

    /**
     * The owner's cart for a change to it, inside change(): claimed for the logged-in customer when it was a
     * visitor's, then read again under its lock, so two changes to one cart happen one after the other and each
     * starts from what the other saved.
     *
     * @return array{?Cart, ?string}
     */
    private function locked(CartOwner $owner): array
    {
        [$cart, $token] = $this->find($owner);

        return [$this->lockedCart($cart), $token];
    }

    private function lockedCart(?Cart $cart): ?Cart
    {
        return $cart === null ? null : $this->carts->find($cart->id(), true);
    }

    /**
     * The owner's cart, claimed for the logged-in customer when it was a visitor's, and a new token when the browser
     * has to be given one.
     *
     * @return array{?Cart, ?string}
     */
    private function find(CartOwner $owner): array
    {
        $cart = $this->held($owner);
        if ($cart === null || $owner->customerId === null || $cart->customerId() !== null) {
            return [$cart, null];
        }

        return $this->loggedIn($cart, $owner->customerId);
    }

    /**
     * The owner's cart, changing nothing: the browser's, unless it is another customer's; else the account's, found
     * by the customer, so a second device needs no token of its own (and does not take it from the first).
     */
    private function held(CartOwner $owner): ?Cart
    {
        // Inside a change, the carts are read locked the first time (PLAN 1127): a cart read first and locked after,
        // the change saw what the transaction fixed before it waited for the lock.
        $lock = $this->transactions->isOpen();
        $cart = $owner->token === null || $owner->token === '' ? null : $this->carts->findByToken($owner->token, $lock);
        if ($cart !== null && $cart->customerId() !== null && $cart->customerId() !== $owner->customerId) {
            // Another customer's cart, left in a shared browser: not this one's to see or order from.
            $cart = null;
        }
        if ($cart !== null && $cart->customerId() === null && $owner->customerId !== null && $cart->isEmpty()) {
            // An empty visitor's cart (the one a guest's order emptied) hides nothing the account's cart holds.
            $cart = $this->carts->findByCustomer($owner->customerId, $lock) ?? $cart;
        }

        return $cart ?? ($owner->customerId === null ? null : $this->carts->findByCustomer($owner->customerId, $lock));
    }

    /** How many files the cart's lines name. */
    private static function files(?Cart $cart): int
    {
        $files = 0;
        foreach ($cart?->lines() ?? [] as $line) {
            $files += \count(array_filter($line->answers(), static fn(string $value): bool => preg_match('/^#[a-f0-9]{64}$/', $value) === 1));
        }

        return $files;
    }

    /**
     * Asks the add-ons' cart rules about the cart as it would be after the change, priced as the cart prices it
     * (CartViews::view): prices by quantity count every line of the product bought, the changed one in its new
     * quantity, and each line costs what its form's answers add. Review OC-003: a rule saw another price before
     * the change than after it.
     *
     * @param list<int> $optionIds
     * @param list<int> $bundleChoices
     * @param string    $extra         what the changed line's answers add to its price
     *
     * @throws CartRuleViolation
     */
    private function checkRules(?Cart $cart, ?int $customerId, ?CartLine $target, int $quantity, int $productId, array $optionIds, array $bundleChoices, string $extra): void
    {
        if ($this->extensions->cartRules() === []) {
            return;
        }
        $customerId = $cart?->customerId() ?? $customerId;
        $others = array_filter($cart?->lines() ?? [], static fn(CartLine $line): bool => $line !== $target && !$line instanceof ChargeLine);
        $ofProduct = [$productId => $quantity];
        foreach ($others as $line) {
            $ofProduct[$line->productId()] = ($ofProduct[$line->productId()] ?? 0) + ($line instanceof GivenLine ? 0 : $line->quantity());
        }
        $checked = [];
        foreach ($others as $line) {
            try {
                $checked[] = CartViews::checkedLine($line, $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), max(1, $ofProduct[$line->productId()]), $customerId, $line->bundleChoices(), (string) FieldAnswers::price($this->views->answersOf($line) ?? []))));
            } catch (NotFound|RuleViolation) {
                // A line no longer for sale is the cart's to show, not this change's.
            }
        }
        $key = $target === null ? 0 : CartViews::lineKey($target);
        $quote = $this->quotes->quote(new QuoteRequest($productId, $optionIds, max(1, $ofProduct[$productId]), $customerId, $bundleChoices, $extra));
        $checked[] = new CheckedLine($key, $quote->productId, $quote->variationId, $quote->sku, $quote->name, $quantity, $quote->unitPrice);
        [$refusedLines, , $closed] = $this->views->refusals(new CheckedCart($customerId, $checked, $this->settings->current()->currency));
        $message = $refusedLines[$key] ?? ($closed ? self::UNCHECKED : null);
        if ($message !== null) {
            throw new CartRuleViolation($message, 'orillacart_cart_refused');
        }
    }

    /**
     * Keeps the lines add-ons' cart line types keep in step with the shopper's own items: catalog products for
     * sale, in their quantity. A type that throws is logged and keeps its lines as they are.
     */
    private function keepAddOns(Cart $cart): void
    {
        $types = $this->extensions->cartLineTypes();
        if ($types === []) {
            return;
        }
        $checked = [];
        foreach ($cart->lines() as $line) {
            if (!$line instanceof ProductLine) {
                continue;
            }
            try {
                $checked[] = CartViews::checkedLine($line, $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), $line->quantity(), $cart->customerId(), $line->bundleChoices())));
            } catch (NotFound|RuleViolation) {
            }
        }
        $own = new CheckedCart($cart->customerId(), $checked, $this->settings->current()->currency);
        foreach ($types as $type) {
            try {
                $items = $type->lines($own);
                $label = $type->label();
                $removable = $type->removable();
            } catch (\Throwable $e) {
                $this->logger->error('The cart line type {type} failed: {message}', ['type' => $type->id(), 'message' => $e->getMessage(), 'exception' => $e]);
                continue;
            }
            $kept = [];
            $charges = [];
            foreach ($items as $item) {
                if ($item instanceof KeptCharge) {
                    $label = trim($item->label);
                    if ($label !== '' && mb_strlen($label) <= 100 && $item->quantity >= 1 && $item->quantity <= Cart::MAX_QUANTITY && preg_match('/^\d{1,11}(\.\d{1,' . Money::DECIMALS . '})?$/', $item->amount) === 1 && !Money::of($item->amount)->isZero()) {
                        $charges[] = ['label' => $label, 'amount' => Money::of($item->amount), 'quantity' => $item->quantity, 'taxable' => $item->taxable, 'taxGroupId' => $item->taxGroupId, 'forProductIds' => array_values(array_filter($item->forProductIds, \is_int(...)))];
                    } else {
                        $this->logger->error('The cart line type {type} kept a charge "{label}: {amount}" that is not a label of up to 100 characters, an amount and a quantity; it is left out.', ['type' => $type->id(), 'label' => $item->label, 'amount' => $item->amount]);
                    }
                    continue;
                }
                if (!$item instanceof KeptItem || $item->quantity < 1 || $item->quantity > Cart::MAX_QUANTITY) {
                    continue;
                }
                try {
                    $quote = $this->quotes->quote(new QuoteRequest($item->productId, $item->optionIds, $item->quantity, $cart->customerId()));
                } catch (NotFound|RuleViolation) {
                    continue;
                }
                if ($quote->forSale) {
                    $kept[] = ['productId' => $item->productId, 'optionIds' => array_values($item->optionIds), 'quantity' => $item->quantity];
                }
            }
            $cart->keepAddOn($type->id(), $label, $removable, $kept, $this->clock->now(), $charges);
        }
    }

    private function variationOf(CartLine $line): ?int
    {
        try {
            return $this->quotes->quote(new QuoteRequest($line->productId(), $line->optionIds(), bundleChoices: $line->bundleChoices()))->variationId;
        } catch (NotFound|RuleViolation) {
            return null;
        }
    }

    private static function checkStock(ItemQuote $quote, int $quantity): void
    {
        if ($quote->available !== null && $quote->available < $quantity) {
            throw new CartRuleViolation(
                $quote->available === 0 ? \sprintf('%s is out of stock.', $quote->name) : \sprintf('Only %d of %s are in stock.', $quote->available, $quote->name),
                'orillacart_insufficient_stock',
            );
        }
    }

    private static function token(): string
    {
        return bin2hex(random_bytes(32));
    }
}
