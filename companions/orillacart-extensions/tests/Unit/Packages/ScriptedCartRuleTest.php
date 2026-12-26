<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedCartRule;
use OrillaCartExtensions\Packages\Application\Host\ContractFunctions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/** A script's cart rule holds for a cart however full it is, and one it cannot check is not ordered. */
final class ScriptedCartRuleTest extends TestCase
{
    private InMemoryFailures $failures;

    public function testARuleThatLooksEveryLineUpHoldsForAFullCart(): void
    {
        $rule = $this->rule("for line in basket.lines {\n if adults(line.product_id) { return [cart.refuse(\"Adults only.\")] }\n }\n return []");

        self::assertSame('Adults only.', $rule->check(self::cart(100))[0]->message ?? null);
    }

    public function testACartItCannotCheckIsAFailureTheShopRefusesFor(): void
    {
        $rule = $this->rule("for line in basket.lines {\n for i in 1..10 { adults(1) }\n }\n return []");

        self::assertContains(FailsClosed::class, class_implements($rule));
        $this->expectException(ProviderUnavailable::class);
        $rule->check(self::cart(100));
    }

    /** It is the extension's mistake, so it is counted and told as one, and the cart is refused as for any failure. */
    public function testAnAnswerThatIsNoRefusalIsTheExtensionsFailure(): void
    {
        foreach (['return ["Adults only."]', 'return "Adults only."', 'return 7'] as $wrong) {
            $rule = $this->rule($wrong);
            try {
                $rule->check(self::cart(1));
                self::fail($wrong);
            } catch (ProviderUnavailable) {
                self::assertSame(['cart_rule adults: check'], array_map(static fn(FailedFunction $one): string => $one->what, $this->failures->since(new \DateTimeImmutable('@0'))), $wrong);
            }
        }
    }

    /** A cart whose last line alone, product 99, is for adults. */
    private static function cart(int $lines): CheckedCart
    {
        return new CheckedCart(null, array_map(static fn(int $line): CheckedLine => new CheckedLine($line, $line === $lines ? 99 : 1, null, null, 'Item', 1, '5'), range(1, $lines)), 'EUR');
    }

    private function rule(string $body): ScriptedCartRule
    {
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            ...new ContractFunctions()->functions(),
            new HostFunction('adults', static fn(Context $c, mixed $product): bool => $product === 99, 1, 1, 'x', null, HostFunction::QUERY, writes: false),
        ]);
        $script = "extension \"adults\" { name: \"Adults\", needs: { cart: read } }\non person_erased fn() { return \"nothing\" }\ncart_rule \"adults\" { fn check(basket) {\n {$body}\n } }\n";
        $clock = new NativeClock();
        $transactions = new ImmediateTransactions();
        $packages = new InMemoryPackageRepository();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        self::assertSame([], array_map(strval(...), $scripts->compile($script, 'adults')->findings));
        $service = new PackageService($packages, $scripts, $clock, new NullLogger(), $transactions, failures: $this->failures = new InMemoryFailures(), settingRules: PlainSettingRules::make());
        $package = new Package('adults', 'Adults', $clock->now());
        $package->write('main.ocs', $script, $clock->now());
        $package->enable([], [], $clock->now());
        $transactions->run(static fn() => $packages->save($package));
        $loaded = $service->loaded()[0];
        $declaration = array_find($loaded->manifest->all(), static fn(array $found): bool => $found['kind'] === 'cart_rule');
        self::assertNotNull($declaration);

        return new ScriptedCartRule($loaded, $declaration, new ScriptRunner($scripts, $service, new NullLogger(), $transactions, $clock));
    }
}
