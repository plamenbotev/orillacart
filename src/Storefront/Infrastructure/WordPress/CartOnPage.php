<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\CartLineView;
use OrillaCart\Cart\Application\Dto\CartView;
use OrillaCart\Checkout\Application\CheckoutSummary;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;

/**
 * The shopper's cart while the Cart block draws the blocks inside it: read and priced once, for every part to draw
 * from. A part anywhere else on the site has no cart to draw, and shows nothing; the editor, which draws one part at
 * a time, is given an example of a cart.
 */
final class CartOnPage
{
    /** @var array<string, mixed>|null */
    private ?array $shown = null;

    public function __construct(
        private readonly CartReads $carts,
        private readonly Shopper $shopper,
        private readonly ShopLinks $links,
        private readonly CheckoutSummary $checkout,
        private readonly AddressChoices $addresses,
    ) {}

    /**
     * @param \Closure(CartView): string $draw draws the blocks inside, which read the cart with shown()
     */
    public function during(\Closure $draw): string
    {
        $before = $this->shown;
        $cart = $this->carts->cart($this->shopper->cart())->cart;
        $this->shown = $this->priced($cart);
        try {
            return $draw($cart);
        } finally {
            $this->shown = $before;
        }
    }

    /**
     * What a part's template draws from; null outside a Cart block.
     *
     * cart: the cart (lines, items, subtotal, orderable); product_urls: {product id: url}; links: the shop's pages;
     * coupons and discount: the codes entered and what they take off, as checkout prices them; estimate: the
     * checkout summary at the customer's saved address or the shop's, and estimated_for: that country's name;
     * shown: that summary too whenever checkout priced the cart, whose lines and subtotal stand in for the cart's,
     * so they add up to the estimate (with tax or without as the cart shows prices, at the customer's rate).
     *
     * @param array<string, mixed> $attributes the part's: `preview` is the editor's
     *
     * @return array<string, mixed>|null
     */
    public function shown(array $attributes): ?array
    {
        return $this->shown ?? (($attributes['preview'] ?? false) === true ? $this->example() : null);
    }

    /**
     * The products in the cart being drawn.
     *
     * @return list<int>
     */
    public function productIds(): array
    {
        $cart = $this->shown['cart'] ?? null;

        return $cart instanceof CartView ? self::products($cart) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function priced(CartView $cart): array
    {
        $priced = null;
        if ($cart->lines !== [] && $cart->orderable) {
            try {
                // Priced as checkout prices it, without an address yet: what the codes take off, and an estimate of
                // tax and shipping at the customer's saved address or the shop's.
                $priced = $this->checkout->summary($this->shopper->cart(), new CheckoutDetails());
            } catch (CheckoutRuleViolation) {
            }
        }

        return [
            'cart' => $cart,
            'coupons' => $priced->coupons ?? [],
            'discount' => $priced->discount ?? '0',
            'estimate' => $priced?->estimatedFor === null ? null : $priced,
            // The lines and subtotal as checkout prices them whenever it does, so they add up to the estimate below:
            // with tax or without as the cart shows prices, and at the customer's rate when it differs from the shop's.
            // Charges come after the items, and are no lines of checkout's: they stay as the cart prices them.
            'shown' => $priced !== null && \count($priced->lines) >= \count(array_filter($cart->lines, static fn(CartLineView $line): bool => $line->type !== 'charge')) ? $priced : null,
            'estimated_for' => $priced?->estimatedFor === null ? null : $this->addresses->countryName($priced->estimatedFor),
            'product_urls' => $this->links->products(self::products($cart)),
            'links' => $this->links->pages(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function example(): array
    {
        $line = static fn(int $id, string $name, int $quantity, string $price, string $total): CartLineView => new CartLineView($id, 0, null, $name, null, [], $quantity, $price, $total, null, null);

        return [
            'cart' => new CartView([
                $line(1, __('An example product', 'orillacart'), 2, '20', '40'),
                $line(2, __('Another product', 'orillacart'), 1, '15', '15'),
            ], 3, '55', true),
            'coupons' => [],
            'discount' => '0',
            'estimate' => null,
            'shown' => null,
            'estimated_for' => null,
            'product_urls' => [],
            'links' => $this->links->pages(),
        ];
    }

    /**
     * @return list<int>
     */
    private static function products(CartView $cart): array
    {
        return array_map(static fn(CartLineView $line): int => $line->productId, $cart->lines);
    }
}
