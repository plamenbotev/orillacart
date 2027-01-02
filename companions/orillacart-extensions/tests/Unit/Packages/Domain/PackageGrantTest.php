<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages\Domain;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Packages\Domain\PackageState;
use PHPUnit\Framework\TestCase;

/** An enabled extension holds the permissions its files declare and a manager granted: no fewer, no more. */
final class PackageGrantTest extends TestCase
{
    public function testAGrantOfWhatTheFilesDoNotAskForIsRefused(): void
    {
        $package = $this->package();

        try {
            $package->enable(['cart:read'], ['cart:read', 'prices:change', 'prices:change'], $this->at());
            self::fail('A permission the files never declared was granted.');
        } catch (PackageRuleViolation $e) {
            self::assertSame('orillacart_extension_permissions_not_declared', $e->errorCode);
            self::assertStringContainsString('does not ask for: prices:change.', $e->getMessage());
        }
        self::assertSame([PackageState::Draft, []], [$package->state(), $package->granted()]);
    }

    public function testAGrantWithoutWhatTheFilesAskForIsRefused(): void
    {
        $package = $this->package();

        try {
            $package->enable(['cart:read', 'http'], ['http'], $this->at());
            self::fail('It was enabled without a permission it needs.');
        } catch (PackageRuleViolation $e) {
            self::assertSame('orillacart_extension_permissions_missing', $e->errorCode);
        }
        self::assertSame([], $package->granted());
    }

    public function testWhatIsKeptIsWhatTheFilesDeclareEachOnce(): void
    {
        $package = $this->package();

        $package->enable(['http', 'cart:read'], ['cart:read', 'http', 'cart:read'], $this->at());

        self::assertSame(['http', 'cart:read'], $package->granted());
    }

    private function package(): Package
    {
        $package = new Package('trade', 'Trade', $this->at());
        $package->write('main.ocs', 'extension "trade" { name: "Trade" }', $this->at());

        return $package;
    }

    private function at(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2027-01-02 12:00:00');
    }
}
