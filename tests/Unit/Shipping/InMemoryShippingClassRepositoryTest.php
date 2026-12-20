<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryShippingClassRepository;
use OrillaCart\Tests\Fixtures\Shipping\ShippingClassRepositoryContract;

/** The tests' shipping classes, to the same contract as MySQL's (DoctrineShippingClassRepositoryTest). */
final class InMemoryShippingClassRepositoryTest extends ShippingClassRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryShippingClassRepository $classes;

    protected function setUp(): void
    {
        $this->classes = new InMemoryShippingClassRepository();
        $this->classes->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function classes(): ShippingClassRepository
    {
        return $this->classes;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
