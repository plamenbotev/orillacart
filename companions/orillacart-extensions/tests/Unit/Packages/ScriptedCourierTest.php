<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\BookedShipment;
use OrillaCart\Extension\Shipping\CustomsDeclaration;
use OrillaCart\Extension\Shipping\CustomsGoods;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShipmentRefused;
use OrillaCart\Extension\Shipping\ShipmentRequest;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedCourier;
use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Packages\Application\Host\CacheFunctions;
use OrillaCartExtensions\Packages\Application\Host\ExtensionFunctions;
use OrillaCartExtensions\Packages\Application\Host\ShippingFunctions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRunLog;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\ShopTargets;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * PLAN 1138: a scripted courier says for sure that it did not book a shipment with `fail refused(…)`, which the
 * shop reads as ShipmentRefused and lets the items go. Anything else that keeps it from answering with a booking
 * (`fail unavailable`, an error, a wrong answer) leaves it unknown whether the courier booked it: ProviderUnavailable,
 * after which the shop holds the items until it checked. Before, every failure was ProviderUnavailable, so a script
 * courier could never say no for sure.
 */
final class ScriptedCourierTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "couriers" { name: "Couriers", needs: { } }
        on person_erased nothing
        shipping_method "relay" {
          name: "Relay"
          settings {
            api_key: secret { label: "API key" }
            depot: text { label: "Depot" }
          }
          fn quote(shipment, settings) { return [] }
          fn create_shipment(request, settings) {
            if request.postcode == "0000" { fail refused("We do not deliver there.") }
            if request.postcode == "9999" { fail unavailable("The courier timed out.") }
            if request.postcode == "1111" { return 1 / 0 }
            if request.postcode == "2222" { return "booked" }
            if request.postcode == "3333" {
              log.info("from " ~ settings.depot ~ " with " ~ settings.api_key)
              fail unavailable("No answer to " ~ settings.api_key ~ ".")
            }
            if request.customs != null {
              let one = request.customs.goods[0]
              return shipping.booked([request.customs.import_scheme, request.customs.import_number, one.customs_code, one.origin_country, one.quantity, one.value|amount, one.seller_number, one.part_number, one.no_barcode ? "none" : one.barcode]|join(" "))
            }
            return shipping.booked("R-" ~ request.reference)
          }
        }

        OCS;

    public function testOnlyARefusalSaysTheCourierDidNotBookIt(): void
    {
        $courier = $this->courier();

        self::assertSame('R-100', $courier->createShipment($this->request('1000'), new Settings([]))->number);
        try {
            $courier->createShipment($this->request('0000'), new Settings([]));
            self::fail('a refusal is a sure "not booked"');
        } catch (ShipmentRefused $e) {
            self::assertSame('We do not deliver there.', $e->getMessage());
        }
        foreach (['9999' => 'The courier timed out.', '1111' => 'Division by zero', '2222' => 'where BookedShipment was expected'] as $postcode => $why) {
            try {
                $courier->createShipment($this->request((string) $postcode), new Settings([]));
                self::fail('not known whether it booked: ' . $postcode);
            } catch (ProviderUnavailable $e) {
                self::assertStringContainsString($why, $e->getMessage());
            }
        }
    }

    /** What the shop keeps for a courier is not among the extension's own settings, and as secret as they are. */
    public function testASecretOfTheCouriersIsHiddenInWhatItsRunLeaves(): void
    {
        $runs = new InMemoryRunLog();
        try {
            $this->courier($runs)->createShipment($this->request('3333'), new Settings(['api_key' => 'courier-key-1', 'depot' => 'Sofia-West']));
            self::fail('it fails with its key');
        } catch (ProviderUnavailable $e) {
            self::assertStringContainsString('No answer to •••.', $e->getMessage());
        }

        $kept = $runs->recent('couriers')[0];
        self::assertSame('No answer to •••.', $kept->message());
        self::assertSame([['level' => 'info', 'message' => 'from Sofia-West with •••']], $kept->used()['log'] ?? null);
    }

    /** Design 97: a parcel that crosses a customs border comes with what to declare. */
    public function testTheScriptIsToldWhatCustomsAsks(): void
    {
        $goods = new CustomsGoods(10, 11, 'Shirt – S', 2, 'T-shirt, cotton', '610910', 'BG', '20', '40', '0.3', 'SHIRT-S', 'TS-S', null, true);
        $customs = new CustomsDeclaration('ioss', 'IM2760000001', 'EUR', 'kg', [$goods]);

        self::assertSame('ioss IM2760000001 610910 BG 2 40.00 SHIRT-S TS-S none', $this->courier()->createShipment($this->request('1000', $customs), new Settings([]))->number);
    }

    /** The courier has booked by now: a link nobody agreed to goes, and the number stays. */
    public function testATrackingLinkIsOfTheShopOrOfASiteAgreedTo(): void
    {
        $context = new Context(HostCatalog::of(new ShippingFunctions(new ShopTargets())->functions()), new Budget(), new Grant('post', ['http', 'embed:track.post.example'], ['api.post.example']));
        $link = static function (?string $url) use ($context): ?string {
            $booked = $context->call('shipping.booked', ['P1', $url]);
            self::assertInstanceOf(BookedShipment::class, $booked);
            self::assertSame('P1', $booked->number);

            return $booked->trackingUrl;
        };

        foreach ([null, 'https://api.post.example/t/1', 'https://Track.post.example/t/1', 'https://shop.example/track?n=1'] as $kept) {
            self::assertSame($kept, $link($kept));
        }
        $quiet = \count($context->log());
        foreach (['https://evil.example/login', 'https://track.post.example.evil.example/', 'https://track.post.example@evil.example/', 'http://track.post.example/'] as $gone) {
            self::assertNull($link($gone), $gone);
        }
        self::assertSame(0, $quiet);
        // A browser reads the backslash as a slash, and would open evil.example: the address goes as it was checked.
        self::assertSame('https://evil.example@shop.example/t', $link('https://evil.example\\@shop.example/t'));
        self::assertNull($link('https://evil.example\\@track.post.example/t'));
        self::assertStringContainsString('The tracking link is left out: https://evil.example/login', implode('', array_column($context->log(), 'message')));
    }

    private function request(string $postcode, ?CustomsDeclaration $customs = null): ShipmentRequest
    {
        return new ShipmentRequest('100', 'economy', 'Ada', '+359', 'ada@example.com', '1 Street', 'Sofia', $postcode, 'BG', null, null, new Shipment('BG', null, $postcode, [], '40.00', 'EUR', 'kg', 'cm'), null, '40.00', customs: $customs);
    }

    private function courier(?InMemoryRunLog $runs = null): ScriptedCourier
    {
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new CacheFunctions(self::createStub(ExtensionCache::class))->functions(), ...new ExtensionFunctions(new NullLogger(), static fn(): never => throw new \LogicException('Not in this test.'))->functions(), ...new ShippingFunctions(new ShopTargets())->functions()]);
        $at = new \DateTimeImmutable('2026-12-20');
        $package = new Package('couriers', 'Couriers', $at);
        $package->write('main.ocs', self::SCRIPT, $at);
        $package->enable([], [], $at);
        $repo = InMemoryPackageRepository::holding($package);
        $transactions = new ImmediateTransactions();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($repo, $scripts, new MockClock('2026-12-20 12:00:00'), new NullLogger(), $transactions);
        $runner = new ScriptRunner($scripts, $service, new NullLogger(), $transactions, new \Symfony\Component\Clock\NativeClock(), $runs);
        $loaded = array_values($service->loaded())[0];
        foreach ($loaded->manifest->all() as $declared) {
            if ($declared['kind'] === 'shipping_method') {
                return new ScriptedCourier($loaded, $declared, $runner);
            }
        }
        self::fail('the script declares a shipping method');
    }
}
