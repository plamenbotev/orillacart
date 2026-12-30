<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/** What a coupon an add-on makes takes off (API 63). */
enum Discount: string
{
    /** A percentage off each item it applies to. */
    case Percent = 'percent';
    /** An amount off the order. */
    case OrderAmount = 'order_amount';
    /** An amount off each item it applies to. */
    case ItemAmount = 'item_amount';
    /** The cheapest way to ship offered costs nothing. */
    case FreeShipping = 'free_shipping';
}
