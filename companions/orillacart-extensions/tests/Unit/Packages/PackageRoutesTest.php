<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\UploadedFile;
use OrillaCart\Packages\Application\CallerRights;
use OrillaCart\Packages\Application\ObjectStore;
use OrillaCart\Packages\Application\PackageArchives;
use OrillaCart\Packages\Application\PackageRefusals;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageNotFound;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Http\Answers;
use OrillaCart\Packages\Http\PackageRoutes;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** The extensions' own routes on the shop's public API: the same answers, statuses, codes and words as before (PLAN 1305). */
final class PackageRoutesTest extends TestCase
{
    private const array NOTES = ['id' => 'notes', 'name' => 'Notes', 'files' => ['main.ocs' => "extension \"notes\" { name: \"Notes\" }\n"]];

    public function testAnInstalledExtensionIsAnsweredWithItsNamesInSnakeCase(): void
    {
        $answer = $this->routes()->install(new Request('POST', [], [], self::NOTES, '', [], 1, []));

        self::assertSame(201, $answer->status);
        self::assertIsArray($answer->data);
        self::assertSame(['notes', 'draft', 0, null], [$answer->data['id'], $answer->data['state'], $answer->data['failures'], $answer->data['last_problem']]);
        self::assertIsArray($answer->data['files']);
        self::assertIsArray($answer->data['files'][0]);
        self::assertSame(['path', 'content', 'updated_at'], array_keys($answer->data['files'][0]));
    }

    public function testARefusalKeepsItsStatusItsCodeAndWhatTheScreenAsksWith(): void
    {
        $routes = $this->routes();
        $routes->install(new Request('POST', [], [], self::NOTES, '', [], 1, []));

        self::assertSame([404, 'orillacart_extension_not_found', []], $this->refused(static fn() => $routes->show(new Request('GET', ['id' => 'none'], [], [], '', [], 1, []))));
        self::assertSame([409, 'orillacart_extension_installed', ['extension' => ['id' => 'notes', 'name' => 'Notes']]], $this->refused(static fn() => $routes->import(new Request('POST', [], [], self::NOTES, '', [], 1, []))));
        $other = $this->refused(static fn() => $routes->replace(new Request('POST', ['extension' => 'other'], [], self::NOTES, '', [], 1, [])));
        self::assertSame([422, 'orillacart_invalid_input'], \array_slice($other, 0, 2));
        self::assertSame(['violations' => [['field' => 'grant[1]', 'message' => 'This value is not valid.']]], $this->refused(static fn() => $routes->enable(new Request('POST', ['id' => 'notes'], [], ['grant' => ['orders', '*']], '', [], 1, [])))[2]);
    }

    public function testAZipIsNeededAndHasItsMost(): void
    {
        $routes = $this->routes();

        foreach ([[], ['file' => new UploadedFile('a.zip', '/nowhere', PackageArchives::MAX_SIZE + 1)]] as $files) {
            $details = $this->refused(static fn() => $routes->upload(new Request('POST', [], [], [], '', [], 1, $files)))[2];
            self::assertIsArray($details['violations']);
            self::assertSame(['file'], array_column($details['violations'], 'field'));
        }
    }

    public function testTheOwnerReadsWhatAnUninstallTakes(): void
    {
        $routes = $this->routes();
        $routes->install(new Request('POST', [], [], self::NOTES, '', [], 1, []));

        self::assertStringContainsString('"Notes" (notes) for good', $routes->sayUninstall(['id' => 'notes']));
        $routes->uninstall(new Request('DELETE', ['id' => 'notes'], [], [], '', [], 1, []));
        $this->expectException(PackageNotFound::class);
        $routes->sayUninstall(['id' => 'notes']);
    }

    /**
     * @param \Closure(): Answer $call
     *
     * @return array{int, string, array<string, mixed>}
     */
    private function refused(\Closure $call): array
    {
        try {
            $call();
        } catch (Refused $e) {
            return [$e->status, $e->errorCode, $e->details];
        }
        self::fail('It was not refused.');
    }

    private function routes(): PackageRoutes
    {
        /** @var \ArrayObject<string, Package> $held */
        $held = new \ArrayObject();
        $packages = self::createStub(PackageRepository::class);
        $packages->method('all')->willReturnCallback(static fn(): array => array_values($held->getArrayCopy()));
        $packages->method('find')->willReturnCallback(static fn(string $slug): ?Package => $held[$slug] ?? null);
        $packages->method('save')->willReturnCallback(static function (Package $package) use ($held): void {
            $held[$package->slug()] = $package;
        });
        $packages->method('remove')->willReturnCallback(static function (Package $package) use ($held): void {
            unset($held[$package->slug()]);
        });
        $catalog = HostCatalog::of(new Builtins()->functions());
        $service = new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-22 12:00:00'), new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make());
        $words = new GettextTranslations();

        return new PackageRoutes($service, self::createStub(ObjectStore::class), self::createStub(CallerRights::class), new Answers($words, new PackageRefusals($words)));
    }
}
