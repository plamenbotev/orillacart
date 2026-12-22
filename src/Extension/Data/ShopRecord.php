<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/** The shop's records an add-on may put fields of its own on (RecordField). Since version 42. */
enum ShopRecord: string
{
    /** By the product's id. */
    case Product = 'product';
    /** By the order's number. */
    case Order = 'order';
    /** By the customer's id: their account in WordPress. */
    case Customer = 'customer';
}
