<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\RunFunction;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * The console runs what a manager approved: an enabled extension's files as enabled with what was granted then, and
 * a draft's or a disabled one's saved files with nothing granted. Disabling forgets the grant.
 */
final class PackageConsoleTest extends TestCase
{
    private const string APPROVED = <<<'OCS'
        extension "peek" { name: "Peek", needs: { orders: [read] } }
        on person_erased fn() { return "nothing" }
        fn look() { return shop.orders.find(5) }
        fn secret() { return settings.get("api_secret") }
        OCS;

    private const string EDITED = <<<'OCS'
        extension "peek" { name: "Peek", needs: { orders: [read], customers: [read] } }
        on person_erased fn() { return "nothing" }
        fn look() { return shop.customers.find(5) }
        fn secret() { return settings.get("api_secret") }
        OCS;

    private Package $package;

    protected function setUp(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $this->package = new Package('peek', 'Peek', $at);
        $this->package->write('main.ocs', self::APPROVED . "\n", $at);
        $this->package->changeSettings(['api_secret' => 'stored-secret'], ['api_secret'], $at);
    }

    public function testAnEnabledExtensionsConsoleRunsTheFilesItWasEnabledWith(): void
    {
        $this->package->enable(['orders:read'], ['orders:read'], new \DateTimeImmutable('2026-11-10'));
        $this->package->write('main.ocs', self::EDITED . "\n", new \DateTimeImmutable('2026-11-10'));

        $run = $this->service()->run('peek', new RunFunction('look'));

        self::assertTrue($run->ok, (string) json_encode($run->failure));
        self::assertSame('order 5', $run->result, 'the edit waits for a manager to enable it again');
    }

    /** What the console answers hides a secret as what it fails with does. */
    public function testTheConsoleShowsNoSecretInAnAnswer(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $this->package->write('main.ocs', self::APPROVED . "\nfn told() { let s = settings.get(\"api_secret\"); return { a: [s, \"key=\" ~ s], b: { 0: s }, n: 5 } }\n", $at);
        $this->package->enable(['orders:read'], ['orders:read'], $at);

        $run = $this->service()->run('peek', new RunFunction('told'));

        self::assertSame('{"a":["•••","key=•••"],"b":{"0":"•••"},"n":5}', json_encode($run->result, \JSON_UNESCAPED_UNICODE));
        self::assertSame('•••', $this->service()->run('peek', new RunFunction('secret'))->result);
    }

    public function testADraftsConsoleHasNothingGranted(): void
    {
        $service = $this->service();

        $look = $service->run('peek', new RunFunction('look'));
        $secret = $service->run('peek', new RunFunction('secret'));

        self::assertFalse($look->ok);
        self::assertStringContainsString('not granted', (string) json_encode($look->failure));
        self::assertNull($secret->result, 'a draft reads no stored setting');
        self::assertSame([], $service->grantOf($this->package)->hosts);
    }

    /** What the extension cached and its settings are those of the files somebody approved. */
    public function testAnUnapprovedConsoleKeepsWhatItSetsForTheRunAlone(): void
    {
        $service = $this->service();
        $service->writeFile('peek', 'main.ocs', self::APPROVED . "\nsettings { api_secret: secret { label: \"Secret\", goes_with: [] } }\nfn keep() { settings.set(\"api_secret\", \"mine\"); cache.set(\"a\", 5, 60); return [cache.get(\"a\"), cache.get(\"token\"), settings.get(\"api_secret\")] }\n");

        self::assertSame([5, null, 'mine'], $service->run('peek', new RunFunction('keep'))->result);
        self::assertSame(['api_secret' => 'stored-secret'], $this->package->settings());

        $service->enable('peek', new EnablePackage($this->package->filesDigest(), ['orders:read']));
        self::assertSame([5, 'the shop’s token', '•••'], $service->run('peek', new RunFunction('keep'))->result);
    }

    public function testAnEditIsNotNamedWhileTheApprovedFilesRun(): void
    {
        $service = $this->service();
        $service->enable('peek', new EnablePackage($this->package->filesDigest(), ['orders:read']));
        $renamed = str_replace('name: "Peek"', 'name: "The shop"', self::APPROVED) . "\n";

        self::assertSame('Peek', $service->writeFile('peek', 'main.ocs', $renamed)->name);
        self::assertSame('The shop', $service->enable('peek', new EnablePackage($this->package->filesDigest(), ['orders:read']))->name);
    }

    public function testADisabledExtensionForgetsItsGrantAndItsConsoleHasNothing(): void
    {
        $this->package->enable(['orders:read'], ['orders:read'], new \DateTimeImmutable('2026-11-10'));
        $this->package->disable(new \DateTimeImmutable('2026-11-10'));

        self::assertSame([], $this->package->granted());
        $look = $this->service()->run('peek', new RunFunction('look'));
        self::assertFalse($look->ok);
        self::assertStringContainsString('not granted', (string) json_encode($look->failure));
    }

    public function testALimitOfTheShopsEndsAConsoleRunUnavailableAsOnTheWeb(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $this->package->write('main.ocs', self::APPROVED . "\nfn busy() {\n  try { return shop.orders.hourly() } catch e { return \"caught\" }\n}\n", $at);
        $this->package->enable(['orders:read'], ['orders:read'], $at);

        $run = $this->service()->run('peek', new RunFunction('busy'));

        self::assertFalse($run->ok);
        self::assertNull($run->stopped, 'not a budget the script used up');
        self::assertSame(['kind' => 'unavailable', 'message' => 'The extension made its orders for this hour; try again in 10 minutes', 'data' => ['retry_after' => 600]], $run->failure);
    }

    public function testASaveAnswersWithTheFileSavedNotTheWholeExtension(): void
    {
        $service = $this->service();
        $service->writeFile('peek', 'templates/big.html', str_repeat('<p>Long.</p>', 2000));

        $saved = $service->writeFile('peek', 'main.ocs', self::EDITED . "\n");
        $contents = array_column(array_map(static fn($file): array => ['path' => $file->path, 'content' => $file->content], $saved->files ?? []), 'content', 'path');
        self::assertSame(self::EDITED . "\n", $contents['main.ocs']);
        self::assertArrayHasKey('templates/big.html', $contents, 'every file is listed');
        self::assertNull($contents['templates/big.html'], 'without its content: the screen has it');
        self::assertNotNull(array_column(array_map(static fn($file): array => ['path' => $file->path, 'content' => $file->content], $service->package('peek')->files ?? []), 'content', 'path')['templates/big.html'], 'reading it gives them all');
        self::assertSame([null, null], array_map(static fn($file): ?string => $file->content, $service->check('peek')->files ?? []));
    }

    public function testDeletingAFileDescribesTheExtensionFromTheFilesLeft(): void
    {
        $service = $this->service();
        $service->writeFile('peek', 'broken.ocs', "fn (\n");
        // While it does not compile, the name its files give is not yet the extension's.
        self::assertSame('Peek', $service->writeFile('peek', 'main.ocs', str_replace('name: "Peek"', 'name: "Peek Two"', self::APPROVED) . "\n")->name);

        self::assertSame('Peek Two', $service->deleteFile('peek', 'broken.ocs')->name, 'as saving a file would have named it');
    }

    public function testASecretWithoutGoesWithIsPointedOutWhereItIsDeclared(): void
    {
        $service = $this->service();
        $settings = "\nsettings {\n  api_secret: secret { label: \"Secret\" }\n  points: number { label: \"Points\" }\n}\n";
        $findings = $service->writeFile('peek', 'main.ocs', self::APPROVED . $settings)->findings ?? [];
        self::assertCount(1, $findings, implode('; ', $findings));
        self::assertStringStartsWith('main.ocs: The secret "api_secret" names no goes_with', $findings[0]);
        self::assertStringContainsString('(line 6, column 1)', $findings[0]);

        $named = str_replace('label: "Secret" }', 'label: "Secret", goes_with: [] }', $settings);
        self::assertSame([], $service->writeFile('peek', 'main.ocs', self::APPROVED . $named)->findings);
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('shop.orders.find', static fn(Context $c, mixed $id): string => 'order ' . Ops::text($id), 1, 1, '', 'orders:read', HostFunction::QUERY),
            new HostFunction('cache.get', static fn(Context $c, mixed $key): mixed => $key === 'a' ? 5 : 'the shop’s token', 1, 1, '', null, HostFunction::QUERY),
            new HostFunction('cache.set', static fn(Context $c, mixed $key, mixed $value, mixed $seconds): null => null, 3, 3, '', null, HostFunction::QUERY, writes: true),
            new HostFunction('settings.set', static fn(Context $c, mixed $key, mixed $value): null => null, 2, 2, '', writes: true),
            new HostFunction('shop.orders.hourly', static fn(Context $c): never => throw new LimitReached('The extension made its orders for this hour; try again in 10 minutes', ['retry_after' => 600]), 0, 0, '', 'orders:read', HostFunction::QUERY),
            new HostFunction('shop.customers.find', static fn(Context $c, mixed $id): string => 'customer ' . Ops::text($id), 1, 1, '', 'customers:read', HostFunction::QUERY),
        ]);
        $package = $this->package;

        return new PackageService(new class ($package) implements PackageRepository {
            public function __construct(private readonly Package $package) {}

            public function all(): array
            {
                return [$this->package];
            }

            public function find(string $slug): ?Package
            {
                return $slug === $this->package->slug() ? $this->package : null;
            }

            public function locked(string $slug): ?Package
            {
                return $this->find($slug);
            }

            public function save(Package $package): void {}

            public function remove(Package $package): void {}
        }, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-11-10 12:00:00'), new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make());
    }
}
