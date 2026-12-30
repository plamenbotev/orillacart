<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Customer;

/** A customer group of the shop's, which price rules may give prices of its own (API 62). */
final readonly class CustomerGroup
{
    public function __construct(public int $id, public string $name) {}
}
