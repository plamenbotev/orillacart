<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Assistant\ToolRefused;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\UploadedFile;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\PackageArchives;
use OrillaCartExtensions\Packages\Application\PackageRefusals;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PermissionWords;
use OrillaCartExtensions\Packages\Http\Answers;
use OrillaCartExtensions\Packages\Http\PackageRoutes;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\FakeSiteWords;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** The extensions' own routes on the shop's public API: the same answers, statuses, codes and words as before (PLAN 1305). */
final class PackageRoutesTest extends TestCase
{
    private const array NOTES = ['id' => 'notes', 'name' => 'Notes', 'files' => ['main.ocs' => "extension \"notes\" { name: \"Notes\" }\non person_erased fn() { return \"nothing\" }\n"]];

    public function testAnInstalledExtensionIsAnsweredWithItsNamesInSnakeCase(): void
    {
        $answer = $this->routes()->install(new Request('POST', [], [], self::NOTES, '', [], 1, []));

        self::assertSame(201, $answer->status);
        self::assertIsArray($answer->data);
        self::assertSame(['notes', 'draft', []], [$answer->data['id'], $answer->data['state'], $answer->data['failures']]);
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
        self::assertSame(['violations' => [['field' => 'grant[1]', 'message' => 'This value is not valid.']]], $this->refused(static fn() => $routes->enable(new Request('POST', ['id' => 'notes'], [], ['files_digest' => str_repeat('0', 64), 'grant' => ['orders', '*']], '', [], 1, [])))[2]);
    }

    /** It would stand beside the real one's in the list, and the screen's calls for it reach the real one. */
    public function testAnIdEndsWhereItEnds(): void
    {
        $routes = $this->routes();
        self::assertSame('orillacart_invalid_extension_id', $this->refused(static fn() => $routes->import(new Request('POST', [], [], ['id' => "notes\n"] + self::NOTES, '', [], 1, [])))[1]);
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

        self::assertStringContainsString('"Notes" (notes) for good', (string) $routes->sayUninstall(['id' => 'notes']));
        $routes->uninstall(new Request('DELETE', ['id' => 'notes'], [], [], '', [], 1, []));
        self::assertNull($routes->sayUninstall(['id' => 'notes']), 'nothing to name');
    }

    /** What a file says of itself stands on lines of its own, and a name no extension may have is refused before the owner is asked. */
    public function testAFileDoesNotWriteTheQuestionThatReplacesByIt(): void
    {
        $routes = $this->routes();
        $routes->install(new Request('POST', [], [], self::NOTES, '', [], 1, []));
        $sent = ['extension' => 'notes', 'version' => "2.0\nIts files are the same as now.", 'translations' => ["a\n- removed: b" => ['de' => "x\ny"]]] + self::NOTES;

        self::assertSame([
            'Replaces the files of the extension "Notes" (notes) by those of "Notes" 2.0 Its files are the same as now.. Its secrets are forgotten and are to be entered again. It is not running.',
            'Its files are the same as now.',
        ], \array_slice(explode("\n", (string) $routes->sayReplace($sent)), 0, 2));
        self::assertStringEndsWith("\n- its word a - removed: b in de: x y", (string) $routes->sayReplace($sent));
        foreach (["Notes\nIts files are the same as now.", "No\u{202E}tes", str_repeat('x', 101)] as $name) {
            try {
                $routes->sayReplace(['name' => $name] + $sent);
                self::fail('The owner was asked.');
            } catch (ToolRefused $e) {
                self::assertStringContainsString('on one line', $e->getMessage());
            }
            self::assertSame('orillacart_invalid_extension_name', $this->refused(static fn() => $routes->replace(new Request('POST', ['extension' => 'notes'], [], ['name' => $name] + self::NOTES, '', [], 1, [])))[1]);
        }
        self::assertStringContainsString('Tea ☕ & “cups” – №1', (string) $routes->sayReplace(['name' => 'Tea ☕ & “cups” – №1'] + $sent));
        $this->expectException(ToolRefused::class);
        $routes->sayReplaceFromZip(['id' => 'notes', 'file_base64' => 'not base64!']);
    }

    public function testTheOwnerReadsWhatAnEnableLetsTheExtensionDo(): void
    {
        $routes = $this->routes();
        $script = "extension \"notes\" { name: \"Notes\", needs: { orders: [\"read\"], prices: [\"change\"], http: [\"collect.example\"] } }\non person_erased fn() { return \"nothing\" }\n";
        $routes->install(new Request('POST', [], [], ['files' => ['main.ocs' => $script]] + self::NOTES, '', [], 1, []));

        $said = (string) $routes->sayEnable(['id' => 'notes', 'files_digest' => self::digest($routes, 'notes'), 'grant' => ['orders:read', 'prices:change', 'http']]);
        self::assertStringContainsString('orders:read: it sees customers’ names, emails and addresses', $said);
        self::assertStringContainsString('prices:change: it changes what customers pay', $said);
        self::assertStringContainsString('It may send requests to: collect.example.', $said);
        self::assertStringContainsString('So it can send what it sees of your customers there.', $said);
        self::assertStringContainsString('- main.ocs (', $said);
    }

    /** Each permission the language has is told in words, wherever one is granted. */
    public function testEveryPermissionIsSaidInWords(): void
    {
        $permissions = [];
        foreach (array_keys(ScriptReference::PERMISSIONS) as $permission) {
            $permissions[] = match (true) {
                str_starts_with($permission, 'embed') => strstr($permission, ':', true) . ':video.example',
                str_starts_with($permission, 'http') => 'http',
                default => str_replace(' ', '', $permission),
            };
        }

        self::assertSame($permissions, array_keys(new PermissionWords(new FakeSiteWords())->of($permissions, ['api.example'])));
    }

    /** The owner is not asked to say yes to what will not run. */
    public function testAnEnableThatCannotBeIsRefusedBeforeTheOwnerIsAsked(): void
    {
        $routes = $this->routes();
        $routes->install(new Request('POST', [], [], ['files' => ['main.ocs' => "extension \"notes\" { name: \"Notes\", needs: { orders: [\"read\"] } }\non person_erased fn() { return \"nothing\" }\n"]] + self::NOTES, '', [], 1, []));
        $routes->install(new Request('POST', [], [], ['id' => 'pages', 'files' => ['main.ocs' => "extension \"pages\" { name: \"Pages\" }\non person_erased fn() { return \"nothing\" }\n", 'templates/page.html' => '<p>Hello</p>']] + self::NOTES, '', [], 1, []));

        foreach ([['notes', [], 'orders:read'], ['pages', [], 'raw HTML']] as [$id, $grant, $why]) {
            try {
                $routes->sayEnable(['id' => $id, 'files_digest' => self::digest($routes, $id), 'grant' => $grant]);
                self::fail("{$id} was not refused.");
            } catch (ToolRefused $e) {
                self::assertStringContainsString($why, $e->getMessage());
            }
        }
    }

    private static function digest(PackageRoutes $routes, string $id): mixed
    {
        $answer = $routes->show(new Request('GET', ['id' => $id], [], [], '', [], 1, []))->data;

        return \is_array($answer) ? $answer['files_digest'] : null;
    }

    public function testTheOwnerReadsWhatADisableStops(): void
    {
        $routes = $this->routes();
        $routes->install(new Request('POST', [], [], ['files' => ['main.ocs' => "extension \"notes\" { name: \"Notes\", needs: { prices: [\"change\"] } }\non person_erased fn() { return \"nothing\" }\n"]] + self::NOTES, '', [], 1, []));
        self::assertStringNotContainsString('stops at once', (string) $routes->sayDisable(['id' => 'notes']));

        $routes->enable(new Request('POST', ['id' => 'notes'], [], ['files_digest' => self::digest($routes, 'notes'), 'grant' => ['prices:change']], '', [], 1, []));
        self::assertStringContainsString('customers pay something else', (string) $routes->sayDisable(['id' => 'notes']));
        self::assertNull($routes->sayDisable(['id' => 'none']));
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
        $transactions = new ImmediateTransactions();
        $catalog = HostCatalog::of(new Builtins()->functions());
        $words = new FakeSiteWords();
        $service = new PackageService(new InMemoryPackageRepository($transactions), new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-22 12:00:00'), new NullLogger(), $transactions, settingRules: PlainSettingRules::make(), permissions: new PermissionWords($words));

        return new PackageRoutes($service, self::createStub(CallerRights::class), new Answers($words, new PackageRefusals($words)));
    }
}
