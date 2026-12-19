<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

/**
 * Who is emailed about a change of an order: everyone, as when a customer orders; or not the shop, about an order it
 * took itself; or no one, when the shop also chose not to email the customer.
 */
enum WhoIsTold
{
    case Everyone;
    case Customer;
    case NoOne;

    /** The customer, if the shop chose to email them, and never the shop, which took the order itself. */
    public static function customerIf(bool $emailCustomer): self
    {
        return $emailCustomer ? self::Customer : self::NoOne;
    }

    public function customer(): bool
    {
        return $this !== self::NoOne;
    }

    public function shop(): bool
    {
        return $this === self::Everyone;
    }
}
