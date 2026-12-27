<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRefundingGateway;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Assert;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/** The payment gateway a script declares, as the shop gets it from an enabled extension, on the host functions given. */
final class ScriptedGateway
{
    /** @param list<string> $permissions */
    public static function of(string $script, string $slug, HostCatalog $catalog, array $permissions = ['http', 'payments:take']): ScriptedRefundingGateway
    {
        $clock = new NativeClock();
        $packages = new InMemoryPackageRepository();
        $transactions = new ImmediateTransactions();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($packages, $scripts, $clock, new NullLogger(), $transactions, settingRules: PlainSettingRules::make());
        Assert::assertSame([], array_map(strval(...), $scripts->compile($script, $slug)->findings));
        $package = new Package($slug, $slug, $clock->now());
        $package->write('main.ocs', $script, $clock->now());
        $package->enable($permissions, $permissions, $clock->now());
        $transactions->run(static fn() => $packages->save($package));
        $loaded = $service->loaded()[0];
        $declaration = array_find($loaded->manifest->all(), static fn(array $found): bool => $found['kind'] === 'payment_gateway');
        Assert::assertNotNull($declaration);

        return new ScriptedRefundingGateway($loaded, $declaration, new ScriptRunner($scripts, $service, new NullLogger(), $transactions, $clock));
    }
}
