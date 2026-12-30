<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\Cart\CartRefused;
use OrillaCart\Extension\Cart\ShopperCart;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\Host\MadeInTheTest;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * `shop.cart`: the cart of the shopper whose page calls one of the extension's routes (design 87), changed as the
 * shop's own buttons change it. A test has a cart of its own, undone with the test.
 */
final readonly class CartFunctions implements HostNamespace
{
    public const string PERMISSION = 'cart:change';
    /** For the extension's frames alone: they read the cart, and change nothing of it. */
    public const string READING = 'cart:read';

    /** @var \WeakMap<Context, ShopperCart> the carts of the tests running, a run's each */
    private \WeakMap $tried;

    public function __construct(
        #[AutowireServiceClosure(Registry::class)]
        private \Closure $registry,
        private MadeInTheTest $inTests,
    ) {
        /** @var \WeakMap<Context, ShopperCart> $tried */
        $tried = new \WeakMap();
        $this->tried = $tried;
    }

    public function functions(): array
    {
        return $this->inTests->saying([
            $this->function('shop.cart.show', static fn(ShopperCart $cart): array => Values::shownCart($cart->show()), 0, 'shop.cart.show(): the cart of the shopper whose page calls the route: { items, subtotal, currency, orderable, lines[{ id, type (product | given | add_on), product_id, variation_id, sku, name, quantity, unit_price, total, changeable, removable, problem }] }. shop.cart works in a route that is no GET, called by orillacart.api() or the shop\'s own script; show() also in a slot of the cart or the checkout', false),
            $this->function('shop.cart.add', static function (ShopperCart $cart, array $given): array {
                $item = $given[0] ?? null;
                if (!\is_array($item)) {
                    throw new ScriptError('shop.cart.add takes a map: { product_id, quantity, option_ids, bundle_choices }.');
                }
                Values::only($item, ['product_id', 'quantity', 'option_ids', 'bundle_choices'], 'shop.cart.add');

                return Values::shownCart($cart->add(Ops::integer($item['product_id'] ?? null), Ops::integer($item['quantity'] ?? 1), self::ids($item, 'option_ids'), self::ids($item, 'bundle_choices')));
            }, 1, 'shop.cart.add({ product_id, quantity, option_ids, bundle_choices }): puts a product in the cart at the shop\'s price, as its button does, and answers the cart as show() does; what the shop refuses (sold out, a cart rule, a product with questions of its own) fails with the words for the shopper. The page draws its cart anew by itself'),
            $this->function('shop.cart.change', static fn(ShopperCart $cart, array $given): array => Values::shownCart($cart->change(Ops::integer($given[0] ?? null), Ops::integer($given[1] ?? null))), 2, 'shop.cart.change(line_id, quantity): how many of a line the shopper has from now on, 0 to take it out; answers the cart, and refuses as add() does'),
            $this->function('shop.cart.remove', static fn(ShopperCart $cart, array $given): array => Values::shownCart($cart->change(Ops::integer($given[0] ?? null), 0)), 1, 'shop.cart.remove(line_id): takes a line out of the cart; answers the cart'),
        ]);
    }

    /** @param \Closure(ShopperCart, list<mixed>): array<string, mixed> $work what it does with the arguments it is given */
    private function function(string $name, \Closure $work, int $arguments, string $summary, bool $writes = true): HostFunction
    {
        $on = static function (ShopperCart $cart, mixed ...$given) use ($work, $name): array {
            try {
                return $work($cart, array_values($given));
            } catch (CartRefused $e) {
                // An answer for the shopper, which the script may pass on.
                throw new ScriptFailure(ScriptFailure::REFUSED, $e->getMessage(), ['code' => $e->errorCode]);
            } catch (\LogicException $e) {
                throw $cart->isHere() ? $e : new ScriptError(\sprintf('%s works in a route that is no GET, called from a page of the shop with orillacart.api(), and shop.cart.show() also in a slot of the cart or the checkout: there is no shopper here.', $name));
            }
        };

        return new HostFunction(
            $name,
            fn(Context $c, mixed ...$given): mixed => $c->measured($on($this->cart(), ...$given)),
            $arguments,
            $arguments,
            $summary,
            self::PERMISSION,
            HostFunction::QUERY,
            fn(Context $c, mixed ...$given): mixed => $c->measured($on($this->tried[$c] ??= $this->cart()->forTrying(), ...$given)),
            $writes,
        );
    }

    private function cart(): ShopperCart
    {
        $registry = ($this->registry)();
        \assert($registry instanceof Registry);

        return $registry->shopperCart();
    }

    /**
     * @param array<mixed> $item
     *
     * @return list<int>
     */
    private static function ids(array $item, string $key): array
    {
        $ids = $item[$key] ?? [];

        return \is_array($ids) ? array_values(array_map(Ops::integer(...), $ids)) : throw new ScriptError(\sprintf('%s is a list of ids.', $key));
    }
}
