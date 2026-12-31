<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Shared\Domain\Money;

/** What was paid for the items a shipment carries. */
final class SentWorth
{
    /**
     * What some of a line's items cost after what came off their price: their share of the line, not rounded.
     *
     * @param bool $withTax as the customer pays for them, which is what the shop owes them for a lost parcel; otherwise
     *                      before tax
     */
    public static function of(OrderView $order, int $position, int $quantity, bool $withTax): Money
    {
        $line = $order->lines[$position];
        $paid = Money::of($line->total)->subtract(Money::of($line->discount));
        if ($withTax !== $order->pricesIncludeTax) {
            $paid = $withTax ? $paid->add(Money::of($line->tax)) : $paid->subtract(Money::of($line->tax));
        }

        return $paid->proportion(Money::of((string) $quantity), Money::of((string) $line->quantity));
    }
}
