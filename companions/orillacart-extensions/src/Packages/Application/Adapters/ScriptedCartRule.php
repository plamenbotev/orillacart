<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Cart\CartRefusal;
use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\FailsClosed;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * `cart_rule "id" { fn check(cart) }`: answers a list of cart.refuse() and cart.refuse_line(), or nothing. A cart it
 * could not check is not ordered (FailsClosed): a rule is there to stop some carts, and one that breaks on a cart
 * must not be the way past it.
 */
final class ScriptedCartRule extends ScriptedProvider implements CartRule, FailsClosed
{
    public function check(CheckedCart $cart): array
    {
        try {
            $answer = $this->call('check', [Values::cart($cart)], items: \count($cart->lines));
        } catch (HandlerFailed $e) {
            return [CartRefusal::cart($e->getMessage())];
        }
        $refusals = [];
        foreach (Ops::iterable($answer === null ? [] : $answer) as $item) {
            $refusal = $this->expect($item, CartRefusal::class, 'check');
            \assert($refusal instanceof CartRefusal);
            $refusals[] = $refusal;
        }

        return $refusals;
    }
}
