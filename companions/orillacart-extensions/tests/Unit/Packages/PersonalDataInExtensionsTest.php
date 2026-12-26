<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Extension\Privacy\SwitchedOff;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\ErasureNotices;
use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PersonalDataInExtensions;
use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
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

/** PLAN 1432, 1433: every extension says what it keeps of people, and one that keeps something and does not run holds an erasure up. */
final class PersonalDataInExtensionsTest extends TestCase
{
    private const string KEEPS = "extension \"calls\" { name: \"Calls\", needs: { customers: read } }\nfn size() { return json.text([1]) }\non person_erased fn(event) { return \"erased\" }\npersonal_data fn(person) { return [] }\n";
    private const string NOTHING = "extension \"calls\" { name: \"Calls\" }\non person_erased fn() { return \"nothing\" }\n";

    private InMemoryPackageRepository $packages;
    private ImmediateTransactions $transactions;
    private PackageService $service;
    /** @var list<array<mixed>> what each notice was given */
    private array $told = [];

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->packages = new InMemoryPackageRepository($this->transactions);
        $this->service = $this->service(HostCatalog::of(new Builtins()->functions()));
    }

    public function testAnExtensionThatDoesNotSayWhatItKeepsIsNotEnabled(): void
    {
        $this->service->install(new InstallPackage('calls', 'Calls', ['main.ocs' => "# Calls\nextension \"calls\" { name: \"Calls\" }\n"]));
        $view = $this->service->package('calls');
        self::assertStringContainsString('does not say what it keeps of people', $view->findings[0] ?? '');
        self::assertStringContainsString('(line 2, column 1)', $view->findings[0] ?? '');

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('on person_erased fn() { return "nothing" }');
        $this->service->enable('calls', new EnablePackage($view->filesDigest ?? ''));
    }

    public function testEachIsToldAndOneThatKeepsNothingHearsNoName(): void
    {
        $this->enabled(self::KEEPS);
        $this->personalData()->erasePerson('ada@example.com', 7);
        self::assertSame([[['event' => 'person_erased', 'arguments' => ['ada@example.com', 7], 'person' => 'ada@example.com']]], $this->told);

        $this->told = [];
        $this->enabled(self::NOTHING);
        $this->personalData()->erasePerson('ada@example.com', 7);
        self::assertSame([[]], $this->told);
    }

    public function testOneSwitchedOffHoldsAnErasureUpByTheFilesItRanWith(): void
    {
        $this->service->install(new InstallPackage('draft', 'Draft', ['main.ocs' => str_replace('calls', 'draft', self::KEEPS)]));
        $this->personalData()->erasePerson('ada@example.com', null);

        $this->enabled(self::KEEPS);
        $this->service->disable('calls');
        $this->service->writeFile('calls', 'main.ocs', self::NOTHING);
        $this->assertHeldUp();

        $this->enabled(self::NOTHING);
        $this->service->disable('calls');
        $this->personalData()->erasePerson('ada@example.com', null);
    }

    public function testOneThatCannotStartHoldsItUpToo(): void
    {
        $this->enabled(self::KEEPS);
        // The shop's next version, whose scripts have no json.text().
        $this->service = $this->service(HostCatalog::of([]), '2');

        $this->assertHeldUp();
    }

    /** One enabled before every extension had to say what it keeps: it does not start after the update, and a draft does not speak for it. */
    public function testOneEnabledBeforeItHadToSayHoldsItUpToo(): void
    {
        $this->service->install(new InstallPackage('calls', 'Calls', ['main.ocs' => "extension \"calls\" { name: \"Calls\", needs: { customers: read, cart: read } }\npersonal_data fn(person) { return [] }\ncart_rule \"age\" { fn check(basket) { return [] } }\n"]));
        $package = $this->packages->find('calls');
        self::assertNotNull($package);
        $package->enable(['customers:read', 'cart:read'], ['customers:read', 'cart:read'], new \DateTimeImmutable('2026-12-01 12:00:00 UTC'));
        $this->transactions->run(fn() => $this->packages->save($package));

        $this->service = $this->service(HostCatalog::of(new Builtins()->functions()));
        $findings = $this->service->package('calls')->findings ?? [];
        self::assertCount(1, $findings, 'nothing else is wrong with it');
        self::assertStringContainsString('does not say what it keeps of people', $findings[0]);
        $running = $this->service->start();
        self::assertSame([[], ['calls']], [$running->loaded, $running->missed], 'its cart rule is missed, not taken for a yes');
        $this->assertHeldUp();

        $this->service->writeFile('calls', 'main.ocs', self::NOTHING);
        $this->assertHeldUp();

        $this->service->enable('calls', new EnablePackage($this->service->package('calls')->filesDigest ?? ''));
        $this->personalData()->erasePerson('ada@example.com', null);
        self::assertSame([[]], $this->told);
    }

    private function assertHeldUp(): void
    {
        $this->told = [];
        foreach ([fn() => $this->personalData()->erasePerson('ada@example.com', null), fn() => $this->personalData()->export('ada@example.com', null, [])] as $ask) {
            try {
                $ask();
                self::fail('It looked done.');
            } catch (SwitchedOff $e) {
                self::assertSame('Calls', $e->name);
            }
        }
        self::assertSame([], $this->told);
    }

    private function enabled(string $script): void
    {
        if ($this->packages->find('calls') === null) {
            $this->service->install(new InstallPackage('calls', 'Calls', ['main.ocs' => $script]));
        } else {
            $this->service->writeFile('calls', 'main.ocs', $script);
        }
        $this->service->enable('calls', new EnablePackage($this->service->package('calls')->filesDigest ?? '', str_contains($script, 'customers: read') ? ['customers:read'] : []));
    }

    private function service(HostCatalog $catalog, string $site = '1'): PackageService
    {
        return new PackageService($this->packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore($site)), new MockClock('2026-12-26 12:00:00'), new NullLogger(), $this->transactions, settingRules: PlainSettingRules::make());
    }

    private function personalData(): PersonalDataInExtensions
    {
        $jobs = self::createStub(Jobs::class);
        $jobs->method('push')->willReturnCallback(function (string $job, array $arguments): void {
            $this->told[] = \is_array($arguments[3] ?? null) ? $arguments[3] : ['none'];
        });
        $catalog = HostCatalog::of(new Builtins()->functions());
        $runner = new ScriptRunner(new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $this->service, new NullLogger(), $this->transactions, new MockClock('2026-12-26 12:00:00'));

        return new PersonalDataInExtensions($this->service, $runner, self::createStub(RunLog::class), self::createStub(Recordings::class), self::createStub(ExtensionCache::class), $this->packages, new ErasureNotices($this->service, $jobs));
    }
}
