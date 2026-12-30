<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Infrastructure\WordPress;

use OrillaCart\Cart\Application\CartAdding;
use OrillaCart\Cart\Application\CartLineChanges;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CartResult;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Cart\Application\Dto\ChangeQuantity;
use OrillaCart\Extension\Cart\CartRefused;
use OrillaCart\Extension\Cart\ShopperCart;
use OrillaCart\Extension\Cart\ShownCart;
use OrillaCart\Extension\Cart\ShownCartLine;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\PageCall;
use OrillaCart\Shared\Http\SiteCookies;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Validation\CommandChecks;

/**
 * The shopper's cart for add-ons (PLAN 1332): the browser's, by its cookie, through the use cases the shop's own
 * buttons call. A change is told to the page in a header of the answer, sent at once and not with the add-on's answer:
 * the page draws itself anew also when the add-on fails after it, and a new cart's token reaches the browser.
 */
final class AddOnShopperCart implements ShopperCart
{
    /** The shop's client in the page reads it (assets/storefront/api.ts). */
    private const string CHANGED = 'X-OrillaCart-Cart: changed';

    /** The page slots of the cart and the checkout; ShopExtension::SLOTS has them all. */
    public const array SLOTS = ['cart_after', 'cart_after_totals', 'cart_before', 'checkout_after_billing', 'checkout_after_details', 'checkout_after_shipping', 'checkout_before_details', 'checkout_before_place_order'];

    /** Whether it is a cart to try an add-on on, and that cart's token once it has one. */
    private bool $trying = false;
    private ?string $tried = null;

    public function __construct(
        private readonly CartAdding $adding,
        private readonly CartLineChanges $lines,
        private readonly CartReads $reads,
        private readonly CommandChecks $checks,
        private readonly Translations $translations,
        private readonly Authorization $authorization,
        private readonly PageCall $page,
    ) {}

    public function isHere(): bool
    {
        return $this->trying || $this->page->isOpen();
    }

    public function forTrying(): self
    {
        $cart = clone $this;
        [$cart->trying, $cart->tried] = [true, null];

        return $cart;
    }

    public function show(): ShownCart
    {
        return self::shown($this->reads->cart(!$this->trying && self::inSlot() ? $this->ofBrowser() : $this->owner())->cart);
    }

    public function add(int $productId, int $quantity = 1, array $optionIds = [], array $bundleChoices = []): ShownCart
    {
        $command = new AddToCart($productId, $optionIds, $quantity, $bundleChoices);

        return $this->changed($command, fn(CartOwner $owner): CartResult => $this->adding->add($owner, $command));
    }

    public function change(int $lineId, int $quantity): ShownCart
    {
        $command = new ChangeQuantity($quantity);

        return $this->changed($command, fn(CartOwner $owner): CartResult => $this->lines->changeQuantity($owner, $lineId, $command));
    }

    /** @param \Closure(CartOwner): CartResult $work */
    private function changed(object $command, \Closure $work): ShownCart
    {
        $owner = $this->owner();
        try {
            $this->checks->check($command);
            $result = $work($owner);
        } catch (RuleViolation|NotFound $e) {
            throw new CartRefused($this->translations->text($e->text), $e->errorCode, $e);
        } catch (\InvalidArgumentException $e) {
            throw new CartRefused($e->getMessage(), 'orillacart_invalid_input', $e);
        }
        $token = $result->newToken ?? $owner->token;
        if ($this->trying) {
            $this->tried = $token;
        } else {
            if ($token !== null) {
                SiteCookies::send(CartOwner::COOKIE, $token, CartRetention::keepSeconds());
            }
            header(self::CHANGED);
        }

        return self::shown($result->cart);
    }

    /** @throws \LogicException when no shopper's page asks */
    private function owner(): CartOwner
    {
        if ($this->trying) {
            return new CartOwner($this->tried);
        }
        if (!$this->page->isOpen()) {
            throw new \LogicException('There is a shopper\'s cart only in a route that is no GET, called from a page of the site; show() also works in the slots of the cart and the checkout.');
        }

        return $this->ofBrowser();
    }

    private function ofBrowser(): CartOwner
    {
        return CartOwner::fromCookie($_COOKIE[CartOwner::COOKIE] ?? null, $this->authorization->userId());
    }

    /** Whether the shop draws its cart or its checkout and asks what to print there: pages that show one shopper's cart, which no cache keeps. */
    private static function inSlot(): bool
    {
        return array_any(self::SLOTS, static fn(string $slot): bool => doing_action('orillacart_' . $slot) !== false);
    }

    private static function shown(CartView $cart): ShownCart
    {
        return new ShownCart(
            array_map(static fn(CartLineView $line): ShownCartLine => new ShownCartLine(
                $line->id,
                $line->type,
                $line->productId,
                $line->variationId,
                $line->sku,
                $line->name,
                $line->quantity,
                $line->unitPrice,
                $line->total,
                $line->quantityChangeable,
                $line->removable,
                $line->problem,
            ), $cart->lines),
            $cart->items,
            $cart->subtotal,
            $cart->currency,
            $cart->orderable,
        );
    }
}
