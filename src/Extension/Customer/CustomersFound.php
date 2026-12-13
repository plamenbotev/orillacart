<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Customer;

/** One page of the customers a search found, and whether there are more after it (API 32). */
final readonly class CustomersFound
{
    /**
     * @param list<CustomerSummary> $customers
     * @param bool                  $more      another page follows; a page may hold fewer than was asked for and still have one
     */
    public function __construct(
        public array $customers,
        public bool $more,
    ) {}
}
