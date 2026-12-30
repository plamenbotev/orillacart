<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/** A coupon just made (API 63): keep its id to withdraw it. */
final readonly class MadeCoupon
{
    public function __construct(public int $id, public string $code) {}
}
