<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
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
        on person_erased fn() { return "nothing" }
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
        $service->enable('sync', new EnablePackage($service->package('sync')->filesDigest ?? '', []));
        $package = $packages->find('sync');
        self::assertNotNull($package);
        $package->changeSettings(['api_key' => 'k-123', 'shop_name' => '', 'last_sync' => ''], ['api_key'], new \DateTimeImmutable('2026-12-19'));
        $packages->save($package);

        $service->setSetting('sync', 'last_sync', '2026-12-19T12:00:00+02:00');

        self::assertSame(['api_key' => 'k-123', 'shop_name' => '', 'last_sync' => '2026-12-19T12:00:00+02:00'], $package->settings());
    }

    public function testASettingTheRunningFilesDoNotDeclareIsRefused(): void
    {
        [$service] = $this->service();
        $service->install(new InstallPackage('sync', 'Sync', ['main.ocs' => self::SCRIPT]));
        $service->enable('sync', new EnablePackage($service->package('sync')->filesDigest ?? '', []));

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('"colour" is not a setting of Sync.');
        $service->setSetting('sync', 'colour', 'red');
    }

    public function testTheRequiredSettingItNamesIsNotCleared(): void
    {
        [$service] = $this->service();
        $service->install(new InstallPackage('sync', 'Sync', ['main.ocs' => self::SCRIPT]));
        $service->enable('sync', new EnablePackage($service->package('sync')->filesDigest ?? '', []));

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('"Shop name" is required.');
        $service->setSetting('sync', 'shop_name', null);
    }

    /** @return array{PackageService, PackageRepository} */
    private function service(): array
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $packages = new InMemoryPackageRepository();

        return [new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-19 12:00:00'), new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make()), $packages];
    }
}
