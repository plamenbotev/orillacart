<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEvent;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/** What a script extension lets the shop's other add-ons know: a field it shares, and an event of its own (PLAN 1525, 1526). */
final class SharedWithAddOnsTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "loyal" { name: "Loyal", language: 28, needs: { customers: read } }
        on person_erased nothing
        fields on customer {
          skin_type: choice { of: ["dry", "oily"], label: "Skin type", shared: true }
          remark: text { label: "Remark" }
        }
        event "reached" { says: "A customer has 100 points", values: { customer: customer, points: number } }
        job "reach" fn(payload) { events.announce("reached", { customer: payload.customer, points: 100 }) }
        test "tells of it" fn() { events.announce("reached", { customer: 12 }) }
        test "says what it does not declare" fn() { events.announce("reached", { email: "ada@example.com" }) }
        test "says what is no event" fn() { events.announce("missed") }
        OCS;

    /** @var list<array<mixed>> */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/loyal', nonce: true);
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'loyal', 'name' => 'Loyal', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $enabled = $this->enableExtension('loyal', ['customers:read']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/loyal', nonce: true);
        parent::tearDown();
    }

    public function testAnotherAddOnReadsAFieldItSharesAndHearsWhenStaffChangeIt(): void
    {
        $this->hear('orillacart_record_fields_changed');
        $customer = $this->actAs('orillacart_customer');
        $this->actAs('administrator');
        $saved = $this->request('PUT', '/customers/' . $customer . '/extensions/loyal', ['fields' => ['skin_type' => 'dry', 'remark' => 'Allergic']], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));

        self::assertSame([['customer', $customer, 'loyal', ['skin_type']]], $this->told);
        $shared = self::shop()->sharedFields();
        self::assertSame(['loyal.skin_type' => 'Skin type'], array_column($shared->on(ShopRecord::Customer), 'title', 'key'));
        self::assertSame(['loyal.skin_type' => 'dry'], $shared->of(ShopRecord::Customer, $customer));
        self::assertSame('dry', $shared->values(ShopRecord::Customer, 'loyal.skin_type', $customer - 1)[$customer] ?? null);
    }

    public function testAnotherAddOnHearsWhatItAnnounces(): void
    {
        $this->hear('orillacart_addon_x_loyal_reached');
        $packages = OnTheSite::get(PackageService::class, self::kernel()->container());
        $declared = $packages->runningManifest('loyal')?->ofKind('event')[0] ?? null;
        self::assertNotNull($declared);
        $shop = self::shop();
        // As the next request does, where another test had this process's add-ons register before the extension was on.
        if (!\in_array('x_loyal_reached', array_column($shop->addOnEvents(), 'name'), true)) {
            $collecting = new \ReflectionProperty(WordPressExtensions::class, 'collecting');
            $collecting->setValue($shop, true);
            $shop->event(new ScriptedEvent('loyal', $declared)->declared(static fn(string $text): string => $text));
            $collecting->setValue($shop, false);
        }

        $shop->jobs()->push(ExtensionWork::RUN, ['loyal', 'job reach', ['job', 'reach', 0], [['customer' => 12]]], null, 'reach-1526');
        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        while ($runner->work([RunAddOnWork::queue()], 100, 'test')->count() > 0);

        self::assertSame([[12, 100.0]], $this->told);
    }

    public function testATestTellsNobodyAndRefusesWhatTheShopWould(): void
    {
        $ran = $this->data($this->request('POST', '/addons/extensions/loyal/test', nonce: true));
        $results = \is_array($ran['tests'] ?? null) ? $ran['tests'] : [];

        self::assertSame([true, false, false], array_column($results, 'ok'), (string) wp_json_encode($ran));
        self::assertSame([['function' => 'events.announce', 'arguments' => ['reached', ['customer' => 12]]]], array_column($results, 'effects')[0] ?? null);
        self::assertStringContainsString('declares no value "email"', stripslashes((string) wp_json_encode($results[1] ?? null)));
        self::assertStringContainsString('declares no event "missed"', stripslashes((string) wp_json_encode($results[2] ?? null)));
    }

    private function hear(string $action): void
    {
        add_action($action, function (mixed ...$arguments): void {
            $this->told[] = $arguments;
        }, 10, 9);
    }

    private static function shop(): WordPressExtensions
    {
        $shop = self::kernel()->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $shop);

        return $shop;
    }
}
