<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/** The shop's coupons, for add-ons that give codes of their own (API 63). The owner finds them by a search of the coupons. */
interface Coupons
{
    /**
     * Makes a coupon. Called inside your transaction it is kept or undone with the rest of your work.
     *
     * @throws \InvalidArgumentException for what makes no coupon, saying why
     */
    public function create(NewCoupon $coupon): MadeCoupon;

    /**
     * Takes back a coupon you made: its code no longer works, and orders that used it keep their discount.
     *
     * @param string $madeBy as you gave it to create()
     *
     * @return bool false for none of yours, such as one the owner deleted
     */
    public function withdraw(string $madeBy, int $id): bool;
}
