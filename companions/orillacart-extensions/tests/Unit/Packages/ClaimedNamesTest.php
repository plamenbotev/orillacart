<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\ClaimedNames;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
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

/** The shop keeps the first part of a name: an extension that took another's would stand in its place, or drop a rule. */
final class ClaimedNamesTest extends TestCase
{
    private const string RULE = 'cart_rule "adults" { fn check(cart) { return null } }';

    private PackageService $packages;
    private WordPressExtensions $registry;

    protected function setUp(): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $this->registry = LoneRegistry::with(new NullLogger(), [static fn(Registry $registry) => $registry->cartRule(new class implements CartRule {
            public function id(): string
            {
                return 'export_limit';
            }

            public function check(CheckedCart $cart): array
            {
                return [];
            }
        })]);
        $transactions = new ImmediateTransactions();
        $this->packages = new PackageService(new InMemoryPackageRepository($transactions), new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-26 12:00:00'), new NullLogger(), $transactions, settingRules: PlainSettingRules::make(), names: new ClaimedNames(fn(): WordPressExtensions => $this->registry));
    }

    public function testANameAnotherExtensionHasIsNotTaken(): void
    {
        $this->enable('licences', self::RULE);

        $this->refused('squatter', self::RULE, 'cart_rule adults (the extension "licences")');
        $this->enable('licences', self::RULE . "\n" . 'order_filter "sent" { label: "Sent" }', written: true);
        $this->refused('second', 'order_filter "sent" { label: "Mine" }', 'order_filter sent (the extension "licences")');
        $this->enable('third', 'product_filter "sent" { label: "A list of its own" }');

        $this->packages->disable('licences');
        $this->enable('squatter', self::RULE, written: true);
        $this->expectException(PackageRuleViolation::class);
        $this->enable('licences', self::RULE, written: true);
    }

    public function testANameOfAPluginsIsNotTaken(): void
    {
        $rule = 'cart_rule "export_limit" { fn check(cart) { return null } }';
        $this->refused('squatter', $rule, 'cart_rule export_limit');
        self::assertTrue($this->registry->isTaken('cartRule', 'export_limit'));
        self::assertFalse($this->registry->isTaken('checkoutField', 'export_limit'));
    }

    /** `payfast` and `payfast_pro`: a tool named by hand under the one reads as the other's. */
    public function testAToolOfARouteHasANameOfItsOwn(): void
    {
        $this->enable('payfast_pro', 'route POST "/refunds" { who: manager } fn(request) { return {} }');

        $this->refused('payfast', 'route POST "/x" { who: manager, tool: "pro_post_refunds" } fn(request) { return {} }', 'route POST /x (the extension "payfast_pro")');
        $this->enable('payfast', 'route POST "/x" { who: public, tool: "pro_post_refunds" } fn(request) { return {} }', written: true);
    }

    private function refused(string $id, string $script, string $said): void
    {
        try {
            $this->enable($id, $script);
            self::fail($said);
        } catch (PackageRuleViolation $e) {
            self::assertSame('orillacart_extension_names_taken', $e->errorCode);
            self::assertStringContainsString($said . '.', $e->getMessage());
        }
    }

    private function enable(string $id, string $script, bool $written = false): void
    {
        $source = "extension \"{$id}\" { name: \"{$id}\", needs: { cart: read } }\non person_erased fn() { return \"nothing\" }\n{$script}\n";
        $written ? $this->packages->writeFile($id, 'main.ocs', $source) : $this->packages->install(new InstallPackage($id, $id, ['main.ocs' => $source]));
        $this->packages->enable($id, new EnablePackage($this->packages->package($id)->filesDigest ?? '', ['cart:read']));
    }
}
