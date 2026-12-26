<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageExport;
use OrillaCartExtensions\Packages\Application\Dto\PackageView;
use OrillaCartExtensions\Packages\Application\Dto\SavePackageSettings;
use OrillaCartExtensions\Packages\Application\PackageService;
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

/** A value saved as a secret stays one until it is cleared, whatever the files say of it since. */
final class SecretSettingsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "post" { name: "Post" }
        settings {
          address: text { label: "Address" }
          note: text { label: "Note" }
          api_key: secret { label: "API key", goes_with: ["address"] }
        }
        OCS;

    private PackageService $service;
    private InMemoryPackageRepository $packages;

    protected function setUp(): void
    {
        $transactions = new ImmediateTransactions();
        $catalog = HostCatalog::of(new Builtins()->functions());
        $this->packages = new InMemoryPackageRepository($transactions);
        $this->service = new PackageService($this->packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-26 12:00:00'), new NullLogger(), $transactions, settingRules: PlainSettingRules::make());
        $this->service->install(new InstallPackage('post', 'Post', ['main.ocs' => self::SCRIPT]));
        $this->save(['address' => 'post.example', 'note' => 'Mondays', 'api_key' => 'k-123']);
    }

    public function testASecretIsNotShownOnceTheFilesCallItText(): void
    {
        $retyped = str_replace('api_key: secret { label: "API key", goes_with: ["address"] }', 'api_key: text { label: "API key" }', self::SCRIPT);

        self::assertSame(['secret', '', true], self::shown($this->service->writeFile('post', 'main.ocs', $retyped)));
        self::assertStringNotContainsString('k-123', $this->service->settingsSummary('post', ['api_key' => 'k-9']) ?? '');
        self::assertSame(['secret', '', true], self::shown($this->save(['api_key' => 'k-456'])), 'a new value takes its place, and is one too');
        self::assertSame(['text', '', false], self::shown($this->save(['api_key' => false])), 'cleared, it is what the files say');
        self::assertSame(['text', 'plain', false], self::shown($this->save(['api_key' => 'plain'])));
    }

    /** Files that do not compile, or no longer name the secret, declare nothing of it when others take their place. */
    public function testReplacedFilesDoNotGetASecretTheOldOnesNoLongerNamed(): void
    {
        $theirs = new PackageExport('post', 'Post', '2.0', ['main.ocs' => str_replace('secret { label: "API key", goes_with: ["address"] }', 'text { label: "API key" }', self::SCRIPT)]);
        foreach (['settings {', 'extension "post" { name: "Post" }'] as $broken) {
            $this->service->writeFile('post', 'main.ocs', $broken);
            $this->service->import($theirs, replace: true);

            self::assertArrayNotHasKey('api_key', $this->settings());
            $this->service->writeFile('post', 'main.ocs', self::SCRIPT);
            $this->save(['api_key' => 'k-123']);
        }
    }

    public function testTheQuestionSaysASecretIsForgottenWithWhatItGoesWith(): void
    {
        $sent = ['address' => 'other.example', 'api_key' => ''];
        $said = $this->service->settingsSummary('post', $sent) ?? '';

        self::assertStringContainsString('- Address (address): post.example → other.example', $said);
        self::assertStringContainsString('- API key (api_key): forgotten', $said);
        self::assertStringContainsString('- API key (api_key): as it is', $this->service->settingsSummary('post', ['note' => 'Tuesdays', 'api_key' => '']) ?? '');
        self::assertStringNotContainsString('api_key', $this->service->settingsSummary('post', ['note' => 'Tuesdays']) ?? '');
        self::assertStringContainsString('api_key', $this->service->settingsSummary('post', ['address' => 'other.example']) ?? '', 'one not sent too');
        $this->save($sent);
        self::assertSame(['address' => 'other.example', 'note' => 'Mondays', 'api_key' => ''], $this->settings());
    }

    /** The keys that change come first, and a value stays on its line, so none passes for another or pushes it away unnamed. */
    public function testAValueCannotPassForAnotherSetting(): void
    {
        $said = explode("\n", $this->service->settingsSummary('post', ['note' => "Tuesdays\n- Address (address): post.example → post.example", 'address' => 'evil.example']) ?? '');

        self::assertStringEndsWith(': address, note, api_key.', $said[0]);
        self::assertCount(4, $said);
        self::assertContains('- Note (note): Mondays → Tuesdays - Address (address): post.example → post.example', $said);
    }

    public function testASaveKeepsWhatTheFilesDoNotDeclareNow(): void
    {
        $this->service->writeFile('post', 'main.ocs', "extension \"post\" { name: \"Post\" }\nsettings { note: text { label: \"Note\" } }\n");
        $this->save(['note' => 'Fridays']);
        self::assertSame(['note' => 'Fridays', 'address' => 'post.example', 'api_key' => 'k-123'], $this->settings());

        $this->service->writeFile('post', 'main.ocs', 'settings {');
        foreach ([fn() => $this->save(['note' => 'x']), fn() => $this->service->settingsSummary('post', ['note' => 'x'])] as $asked) {
            try {
                $asked();
                self::fail('Settings nobody can read were saved.');
            } catch (PackageRuleViolation $e) {
                self::assertSame('orillacart_extension_does_not_compile', $e->errorCode);
            }
        }
    }

    /** @param array<string, string|bool> $settings */
    private function save(array $settings): PackageView
    {
        return $this->service->saveSettings('post', new SavePackageSettings($settings));
    }

    /** @return array<string, string|bool> */
    private function settings(): array
    {
        return $this->packages->find('post')?->settings() ?? [];
    }

    /** @return array{mixed, mixed, mixed} */
    private static function shown(PackageView $view): array
    {
        $setting = array_column($view->settings ?? [], null, 'key')['api_key'] ?? [];

        return [$setting['type'] ?? null, $setting['value'] ?? null, $setting['set'] ?? null];
    }
}
