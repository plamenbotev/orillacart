<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\PackageFileExists;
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
 * "Add file" makes a new file only (PLAN 1107): before, it wrote an empty file over one already at that path.
 */
final class AddingPackageFileTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "notes" { name: "Notes", needs: { } }
        fn hello() { return "hello" }
        OCS;

    public function testANewFileAtAPathTheExtensionHasIsRefusedAndTheFileKept(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));

        try {
            $service->writeFile('notes', 'main.ocs', '', new: true);
            self::fail('A new file over one that is there was written.');
        } catch (PackageFileExists $e) {
            self::assertSame('main.ocs', $e->path);
        }

        self::assertSame(self::SCRIPT, $service->export('notes')->files['main.ocs']);
    }

    public function testANewFileIsMadeAndAFileThereIsStillSaved(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));

        $service->writeFile('notes', 'more.ocs', '', new: true);
        $service->writeFile('notes', 'main.ocs', self::SCRIPT . "\n");

        self::assertSame('', $service->export('notes')->files['more.ocs']);
        self::assertSame(self::SCRIPT . "\n", $service->export('notes')->files['main.ocs']);
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $packages = new InMemoryPackageRepository();

        return new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-19 12:00:00'), new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make());
    }
}
