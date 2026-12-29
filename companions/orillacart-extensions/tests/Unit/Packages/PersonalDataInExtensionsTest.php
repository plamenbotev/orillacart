<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Privacy\NotErased;
use OrillaCart\Extension\Privacy\NotExported;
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
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRunLog;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** PLAN 1432, 1433: every extension says what it keeps of people, and one that keeps something and does not run holds an erasure up. */
final class PersonalDataInExtensionsTest extends TestCase
{
    private const string KEEPS = "extension \"calls\" { name: \"Calls\", needs: { customers: read } }\nfn size() { return json.text([1]) }\non person_erased fn(event) { return true }\npersonal_data fn(person) { return [] }\n";
    private const string NOTHING = "extension \"calls\" { name: \"Calls\" }\non person_erased nothing\n";

    private InMemoryPackageRepository $packages;
    private ImmediateTransactions $transactions;
    private PackageService $service;
    private InMemoryRunLog $runs;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->packages = new InMemoryPackageRepository($this->transactions);
        $this->runs = new InMemoryRunLog($this->transactions);
        $this->service = $this->service(HostCatalog::of(new Builtins()->functions()));
    }

    public function testAnExtensionThatDoesNotSayWhatItKeepsIsNotEnabled(): void
    {
        $this->service->install(new InstallPackage('calls', 'Calls', ['main.ocs' => "# Calls\nextension \"calls\" { name: \"Calls\" }\n"]));
        $view = $this->service->package('calls');
        self::assertStringContainsString('does not say what it keeps of people', $view->findings[0] ?? '');
        self::assertStringContainsString('(line 2, column 1)', $view->findings[0] ?? '');

        $this->expectException(PackageRuleViolation::class);
        $this->expectExceptionMessage('on person_erased nothing');
        $this->service->enable('calls', new EnablePackage($view->filesDigest ?? ''));
    }

    /** PLAN 1484: what keeps the screen's button grey is refused to the REST API and the assistant too. */
    #[TestWith(['needs: { assets: serve }', 'admin_page "/report" { title: "Report", template: "report.html", assets: ["report.js"] } fn(request) { return {} }', 'a file the extension does not have: add assets/report.js'])]
    #[TestWith(['needs: { }', 'route GET "/a b" { who: public } fn(request) { return 1 }', 'cannot answer the path'])]
    #[TestWith(['needs: { }', 'settings { key: secret { label: "Key" }, mode: text { label: "Mode" } }', 'names no goes_with'])]
    public function testOneWithAProblemIsKeptAndNotEnabled(string $needs, string $declared, string $problem): void
    {
        $this->service->install(new InstallPackage('calls', 'Calls', ['main.ocs' => "extension \"calls\" { name: \"Calls\", {$needs} }\non person_erased nothing\n{$declared}\n", 'templates/report.html' => '<p>Report</p>']));
        $view = $this->service->package('calls');
        $findings = $view->findings ?? [];
        self::assertCount(1, $findings, print_r($findings, true));
        self::assertStringContainsString($problem, $findings[0]);

        try {
            $this->service->enable('calls', new EnablePackage($view->filesDigest ?? '', $view->needs), true);
            self::fail('It was enabled.');
        } catch (PackageRuleViolation $e) {
            self::assertSame('orillacart_extension_has_problems', $e->errorCode);
            self::assertStringContainsString($view->findings[0], $e->getMessage(), 'which file and line');
        }
        self::assertSame('draft', $this->service->package('calls')->state);
    }

    /** PLAN 1484: a change with a problem is saved, and what was enabled before runs on. */
    public function testOneThatRunsStaysOnWhileItsChangeHasAProblem(): void
    {
        $this->enabled(self::NOTHING);
        $view = $this->service->writeFile('calls', 'main.ocs', self::NOTHING . "settings { key: secret { label: \"Key\" }, mode: text { label: \"Mode\" } }\n");
        self::assertNotSame([], $view->findings);

        try {
            $this->service->enable('calls', new EnablePackage($view->filesDigest ?? ''));
            self::fail('It was enabled.');
        } catch (PackageRuleViolation) {
            self::assertSame('enabled', $this->service->package('calls')->state);
        }
    }

    /** PLAN 1484: the editor says while one types all that the saved files are told, but for files it did not send. */
    public function testTheEditorsCheckIsTheSavedFilesCheck(): void
    {
        $main = "extension \"calls\" { name: \"Calls\", needs: { assets: serve } }\non person_erased nothing\nsettings { key: secret { label: \"Key\" }, mode: text { label: \"Mode\" } }\nadmin_page \"/report\" { title: \"Report\", template: \"report.html\", assets: [\"report.js\"] } fn(request) { return {} }\n";

        self::assertStringContainsString('names no goes_with', $this->said(['main.ocs' => $main]));
        self::assertStringNotContainsString('report.js', $this->said(['main.ocs' => $main]), 'VS Code sends no assets');
        self::assertStringContainsString('add assets/report.js', $this->said(['main.ocs' => $main, 'assets/other.js' => '']));
    }

    public function testEachIsToldAndOneThatKeepsNothingIsNotAsked(): void
    {
        $this->enabled(str_replace('return true', 'return event.person == "ada@example.com" and event.arguments == ["ada@example.com", 7]', self::KEEPS));
        $this->personalData()->eraseFirst('ada@example.com', 7);
        self::assertSame(['on person_erased ok'], $this->asked());

        $this->enabled(self::NOTHING);
        $this->personalData()->eraseFirst('ada@example.com', 7);
        self::assertSame(['on person_erased ok'], $this->asked(), 'not asked again');
    }

    /** PLAN 1441: it is not done while one of them did not say that it is, and the others had their turn. */
    #[TestWith(['return false'])]
    #[TestWith(['return event.missing'])]
    #[TestWith(['return event.person'])]
    #[TestWith(['if false { return true }'])]
    #[TestWith(['if true { fail unavailable("down") } else { return true }'])]
    public function testOneThatIsNotDoneIsNamed(string $answer): void
    {
        $this->enabled(str_replace('return true', $answer, self::KEEPS));
        $this->service->install(new InstallPackage('later', 'Later', ['main.ocs' => str_replace('calls', 'later', self::KEEPS)]));
        $this->service->enable('later', new EnablePackage($this->service->package('later')->filesDigest ?? '', ['customers:read']));

        try {
            $this->personalData()->eraseFirst('ada@example.com', 7);
            self::fail('It looked done.');
        } catch (NotErased $e) {
            self::assertSame('Calls', $e->name);
        }
        self::assertSame(['on person_erased ' . (str_contains($answer, 'unavailable') ? 'unavailable' : 'error')], $this->asked());
        self::assertSame(['on person_erased ok'], $this->asked('later'));
        self::assertStringNotContainsString('ada@', print_r($this->runs, true));
    }

    /** PLAN 1442: what a person is told is everything is never short of one extension's part. */
    #[TestWith(['fail unavailable("down")'])]
    #[TestWith(['let forgotten = 1'])]
    #[TestWith(['return { phone: "555" }'])]
    #[TestWith(['return [{ phone: "555" }, "555"]'])]
    public function testAnExportThatWouldNotBeWholeIsNotMade(string $answer): void
    {
        $this->enabled(str_replace('return []', $answer, self::KEEPS));
        try {
            $this->personalData()->export('ada@example.com', 7, []);
            self::fail('It looked whole.');
        } catch (NotExported $e) {
            self::assertSame('Calls', $e->name);
        }
    }

    public function testAnExportHoldsAllThatAnExtensionGives(): void
    {
        $given = static fn(int $records): string => str_replace('return []', \sprintf('return %s|map(fn(n) { return { n: n, who: person.email } })', json_encode(range(1, $records), \JSON_THROW_ON_ERROR)), self::KEEPS);
        $this->enabled($given(200));
        $told = $this->personalData()->export('ada@example.com', 7, []);
        self::assertCount(200, $told);
        self::assertSame(['n' => '200', 'who' => 'ada@example.com'], $told[199]->values);

        $this->enabled($given(201));
        $this->expectException(NotExported::class);
        $this->personalData()->export('ada@example.com', 7, []);
    }

    public function testOneSwitchedOffHoldsAnErasureUpByTheFilesItRanWith(): void
    {
        $this->service->install(new InstallPackage('draft', 'Draft', ['main.ocs' => str_replace('calls', 'draft', self::KEEPS)]));
        $this->personalData()->eraseFirst('ada@example.com', null);

        $this->enabled(self::KEEPS);
        $this->service->disable('calls');
        $this->service->writeFile('calls', 'main.ocs', self::NOTHING);
        $this->assertHeldUp();

        $this->enabled(self::NOTHING);
        $this->service->disable('calls');
        $this->personalData()->eraseFirst('ada@example.com', null);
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
        $this->personalData()->eraseFirst('ada@example.com', null);
        self::assertSame([], $this->asked(), 'it keeps nothing, so nobody has to ask it');
    }

    /** @return list<string> the runs of the extension that took the event, and how each ended */
    private function asked(string $extension = 'calls'): array
    {
        return array_values(array_filter(array_map(static fn(ExtensionRun $run): string => $run->what() . ' ' . $run->outcome(), $this->runs->recent($extension)), static fn(string $run): bool => str_starts_with($run, 'on person_erased')));
    }

    /** @param array<string, string> $files what the editor's check says of them */
    private function said(array $files): string
    {
        return implode(' ', array_column($this->service->checkFiles($files), 'message'));
    }

    private function assertHeldUp(): void
    {
        foreach ([fn() => $this->personalData()->eraseFirst('ada@example.com', null), fn() => $this->personalData()->export('ada@example.com', null, [])] as $ask) {
            try {
                $ask();
                self::fail('It looked done.');
            } catch (SwitchedOff $e) {
                self::assertSame('Calls', $e->name);
            }
        }
        self::assertSame([], $this->asked());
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
        $catalog = HostCatalog::of(new Builtins()->functions());
        $runner = new ScriptRunner(new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $this->service, new NullLogger(), $this->transactions, new MockClock('2026-12-26 12:00:00'), $this->runs);

        return new PersonalDataInExtensions($this->service, $runner, self::createStub(RunLog::class), self::createStub(Recordings::class), self::createStub(ExtensionCache::class), $this->packages, new ErasureNotices($this->service, $runner));
    }
}
