<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Application\VatRegistry;
use OrillaCart\Tests\Fixtures\Tax\FakeVatRegistry;
use OrillaCart\Tests\Fixtures\Tax\VatRegistryContract;

/** The tests' VIES, to the same contract as the site's asking the real one (ViesVatRegistryTest). */
final class FakeVatRegistryTest extends VatRegistryContract
{
    private FakeVatRegistry $vies;

    protected function setUp(): void
    {
        $this->vies = new FakeVatRegistry();
    }

    protected function registry(): VatRegistry
    {
        return $this->vies;
    }

    protected function register(string $number, ?string $name): void
    {
        $this->vies->known[$number] = $name;
    }

    protected function goDown(): void
    {
        $this->vies->answers = false;
    }

    protected function comeBack(): void
    {
        $this->vies->answers = true;
    }
}
