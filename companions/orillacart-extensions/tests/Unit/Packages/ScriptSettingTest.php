<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Application\Dto\EnablePackage;
use OrillaCart\Packages\Application\Dto\InstallPackage;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageRuleViolation;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * A script's settings.set changes the one setting it names, checked against what the running files declare
 * (PLAN 1089): another required setting a manager has not filled in yet is no reason to refuse it, and the
 * manager's own values stay as they are.
 */
final class ScriptSettingTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "sync" { name: "Sync", needs: { } }
        settings {
          api_key: secret { label: "API key", required: true }
          shop_name: text { label: "Shop name", required: true }
          last_sync: text { label: "Last synchronised" }
        }
        fn hello() { return "hello" }
        OCS;

    public function testOneSettingIsSavedWhileAnotherRequiredOneIsEmpty(): void
    {
        [$service, $packages] = $this->service();
        $service->install(new InstallPackage('sync', 'Sync', ['main.ocs' => self::SCRIPT]));
        $service->enable('sync', new EnablePackage([]));
        $package = $packages->find('sync');
        self::assertNotNull($package);
        $package->changeSettings(['api_key' => 'k-123', 'shop_name' => '', 'last_sync' => ''], new \DateTimeImmutable('2026-12-19'));

        $service->setSetting('sync', 'last_sync', '2026-12-19T12:00:00+02:00');

        self::assertSame(['api_key' => 'k-123', 'shop_name' => '', 'last_sync' => '2026-12-19T12:00:00+02:00'], $package->settings());
    }

    public function testASettingTheRunningFilesDoNotDeclareIsRefused(): void
    {
        [$service] = $this->service();
        $service->install(new InstallPackage('sync', 'Sync', ['main.ocs' => self::SCRIPT]));
        $service->enable('sync', new EnablePackage([]));

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('"colour" is not a setting of Sync.');
        $service->setSetting('sync', 'colour', 'red');
    }

    public function testTheRequiredSettingItNamesIsNotCleared(): void
    {
        [$service] = $this->service();
        $service->install(new InstallPackage('sync', 'Sync', ['main.ocs' => self::SCRIPT]));
        $service->enable('sync', new EnablePackage([]));

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('"Shop name" is required.');
        $service->setSetting('sync', 'shop_name', null);
    }

    /** @return array{PackageService, PackageRepository} */
    private function service(): array
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $packages = new class implements PackageRepository {
            /** @var array<string, Package> */
            private array $packages = [];

            public function all(): array
            {
                return array_values($this->packages);
            }

            public function enabled(): array
            {
                return array_values(array_filter($this->packages, static fn(Package $package): bool => $package->state()->runs()));
            }

            public function find(string $slug): ?Package
            {
                return $this->packages[$slug] ?? null;
            }

            public function save(Package $package): void
            {
                $this->packages[$package->slug()] = $package;
            }

            public function remove(Package $package): void
            {
                unset($this->packages[$package->slug()]);
            }
        };

        return [new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-19 12:00:00'), new NullLogger(), new ImmediateTransactions()), $packages];
    }
}
