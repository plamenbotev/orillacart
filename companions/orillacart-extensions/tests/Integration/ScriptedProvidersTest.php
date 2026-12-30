<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentReturn;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\PickupQuery;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShipmentItem;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedCourier;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedPaymentGateway;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRefundingGateway;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRegistrant;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * Design 56: a payment gateway and a shipping method written as scripts answer the add-on API's contracts through
 * the adapters, with the scripts' failures turned into what the shop expects, and an extension that keeps failing
 * goes on.
 */
final class ScriptedProvidersTest extends RestTestCase
{
    use ExtensionTablesInMySql;

    private const string SCRIPT = <<<'OCS'
        extension "scripted" {
          name: "Scripted providers"
          version: "1.0"
          needs: { http: ["pay.example", "track.example"], cart: read, orders: read, customers: read, prices: change, payments: take }
        }
        on person_erased nothing

        payment_gateway "scriptpay" {
          name: "ScriptPay"
          headers: ["x-sign"]
          settings { api_key: secret { label: "API key", required: true } }

          fn start(session, settings) {
            if session.amount > money("1000") { fail refused("ScriptPay takes payments up to 1000.") }
            return payment.redirect("https://pay.example/?ref=P" ~ session.payment_id ~ "&key=" ~ settings.api_key, "P" ~ session.payment_id)
          }
          fn reference(back) { return back.query.ref }
          fn returned(reference, back, settings) {
            return back.cancelled ? payment.cancelled(reference) : payment.completed(reference, "TX-" ~ reference, money("12.50"), "EUR")
          }
          fn notified(notification, settings) {
            if notification.headers["x-sign"] != settings.api_key { fail refused("not signed") }
            let event = notification.json
            if event == null { return null }
            return event.status == "paid" ? payment.completed(event.ref, "TX-" ~ event.ref, money(event.amount), "EUR") : payment.failed(event.ref)
          }
          fn refund(request, settings) {
            if request.amount > money("50") { fail refused("Refunds up to 50 only.") }
            return payment.refund_done("R-" ~ request.id)
          }
        }

        shipping_method "scriptship" {
          name: "ScriptShip"
          settings { account: text { label: "Account", required: true } }

          fn quote(shipment, settings) {
            if shipment.postcode == "9999" { fail unavailable("The courier is down.") }
            if shipment.country != "BG" { return [] }
            let base = money("3") + money(shipment.weight)
            return [shipping.rate("economy", "Economy", base, 3), shipping.rate("office", "To an office", base - money("1"), 2, true)]
          }
          fn pickup_points(query, settings) {
            return [shipping.pickup_point("SOF-1", "Office Vitosha", "12 Vitosha Blvd", "9–18")]
          }
          fn create_shipment(request, settings) {
            return shipping.booked("SS-" ~ request.reference, "https://track.example/" ~ request.reference)
          }
          fn track(number, settings) { return shipping.tracking("on_the_way", "Left the depot") }
        }

        payment_gateway "brokenpay" {
          name: "BrokenPay"
          fn start(session, settings) { let x = 1 / 0 }
        }
        OCS;

    private PackageService $packages;
    private ScriptedRegistrant $registrant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        // One container: the registrant's runner and the test read the same entities.
        $container = self::kernel()->container();
        $packages = OnTheSite::get(PackageService::class, $container);
        $this->packages = $packages;
        $registrant = OnTheSite::get(ScriptedRegistrant::class, $container);
        $this->registrant = $registrant;
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
        $this->request('POST', '/addons/extensions', ['id' => 'scripted', 'name' => 'Scripted', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        $enabled = $this->enableExtension('scripted', ['http', 'cart:read', 'orders:read', 'customers:read', 'prices:change', 'payments:take']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    public function testAScriptedGatewayAnswersThePaymentContract(): void
    {
        $gateway = $this->provider('scriptpay');
        self::assertInstanceOf(ScriptedRefundingGateway::class, $gateway, 'it declares refund');
        self::assertSame('ScriptPay', $gateway->defaultName());
        self::assertSame(['api_key'], array_map(static fn($setting): string => $setting->key, $gateway->settings()));
        self::assertSame('Enter aPI key.', $gateway->notReady(new Settings([]), 'EUR', 2), 'a required setting left empty');
        $settings = new Settings(['api_key' => 'k1']);
        self::assertNull($gateway->notReady($settings, 'EUR', 2));

        $start = $gateway->start(new PaymentSession(7, 100, '12.50', 'EUR', 'https://shop/back', 'https://shop/cancel'), $settings);
        self::assertSame(['https://pay.example/?ref=P7&key=k1', 'P7'], [$start->redirectUrl, $start->reference]);

        self::assertSame('P7', $gateway->reference(new PaymentReturn(['ref' => 'P7'], false)));
        $outcome = $gateway->returned('P7', new PaymentReturn(['ref' => 'P7'], false), $settings);
        self::assertSame(['P7', 'completed', 'TX-P7', '12.5000', 'EUR'], [$outcome->reference, $outcome->status, $outcome->transactionId, $outcome->amount, $outcome->currency]);
        self::assertSame('cancelled', $gateway->returned('P7', new PaymentReturn([], true), $settings)->status);

        $paid = $gateway->notified(new Notification(['X-Sign' => 'k1'], (string) json_encode(['ref' => 'P7', 'status' => 'paid', 'amount' => '12.50'])), $settings);
        self::assertSame('completed', $paid?->status);
        self::assertNull($gateway->notified(new Notification(['X-Sign' => 'k1'], 'not json'), $settings), 'nothing to say');
        try {
            $gateway->notified(new Notification(['X-Sign' => 'wrong'], '{}'), $settings);
            self::fail('A refused notification is invalid');
        } catch (\OrillaCart\Extension\Payment\InvalidNotification $e) {
            self::assertSame('not signed', $e->getMessage());
        }

        self::assertSame('R-r1', $gateway->refund(new RefundRequest('r1', 100, 'P7', 'TX-P7', '10.00', 'EUR'), $settings)->reference);
        try {
            $gateway->refund(new RefundRequest('r2', 100, 'P7', 'TX-P7', '80.00', 'EUR'), $settings);
            self::fail('A refused refund');
        } catch (\OrillaCart\Extension\Payment\RefundRefused $e) {
            self::assertSame('Refunds up to 50 only.', $e->getMessage());
        }

        try {
            $gateway->start(new PaymentSession(8, 101, '5000.00', 'EUR', 'https://shop/back', 'https://shop/cancel'), $settings);
            self::fail('Refused at start');
        } catch (ProviderUnavailable $e) {
            self::assertStringContainsString('ScriptPay takes payments up to 1000.', $e->getMessage());
        }
        self::assertSame([], $this->packages->package('scripted')->failures, 'refusing is an answer, not a failure');
    }

    public function testAScriptedShippingMethodQuotesBooksAndTracks(): void
    {
        $method = $this->provider('scriptship');
        self::assertInstanceOf(ScriptedCourier::class, $method, 'it declares create_shipment');
        self::assertFalse($method->isReady(new Settings([])));
        $settings = new Settings(['account' => 'A-1']);
        self::assertTrue($method->isReady($settings));

        $shipment = new Shipment('BG', null, '1000', [new ShipmentItem(2, '1.5'), new ShipmentItem(1, '0.5')], '40.00', 'EUR', 'kg', 'cm');
        $rates = $method->quote($shipment, $settings);
        self::assertSame([['economy', 'Economy', '6.5000', 3, false], ['office', 'To an office', '5.5000', 2, true]], array_map(static fn($rate): array => [$rate->code, $rate->name, $rate->price, $rate->deliveryDays, $rate->toPickupPoint], $rates));
        self::assertSame([], $method->quote(new Shipment('DE', null, '10115', [], '40.00', 'EUR', 'kg', 'cm'), $settings), 'not served');
        try {
            $method->quote(new Shipment('BG', null, '9999', [], '40.00', 'EUR', 'kg', 'cm'), $settings);
            self::fail('The courier is down');
        } catch (ProviderUnavailable $e) {
            self::assertStringContainsString('The courier is down.', $e->getMessage());
        }
        self::assertSame('SOF-1', $method->pickupPoints(new PickupQuery('office', 'BG', '1000', 'Sofia'), $settings)[0]->id ?? null);

        $booked = $method->createShipment(new \OrillaCart\Extension\Shipping\ShipmentRequest('100', 'economy', 'Ada', '+359', 'ada@example.com', '1 Street', 'Sofia', '1000', 'BG', null, null, $shipment, null, '40.00'), $settings);
        self::assertSame(['SS-100', 'https://track.example/100'], [$booked->number, $booked->trackingUrl]);
        self::assertSame(['on_the_way', 'Left the depot'], [$method->track('SS-100', $settings)->status, $method->track('SS-100', $settings)->description]);
    }

    public function testAnExtensionThatKeepsBreakingGoesOnAndSaysWhatFailed(): void
    {
        $broken = $this->provider('brokenpay');
        self::assertInstanceOf(ScriptedPaymentGateway::class, $broken);
        // Logged once a minute at most: the test site's logger prints it.
        $this->expectOutputRegex('/WARNING: The extension "scripted" failed \(payment_gateway brokenpay: start\): Division by zero(?!.*WARNING)/s');
        $session = new PaymentSession(9, 102, '1.00', 'EUR', 'https://shop/back', 'https://shop/cancel');
        for ($attempt = 1; $attempt <= 12; ++$attempt) {
            try {
                $broken->start($session, new Settings([]));
                self::fail('A broken script cannot start a payment');
            } catch (ProviderUnavailable $e) {
                self::assertStringContainsString('Division by zero', $e->getMessage());
            }
        }
        $package = $this->packages->package('scripted');
        self::assertSame(['enabled', ['payment_gateway brokenpay: start']], [$package->state, array_column($package->failures, 'what')]);
        self::assertNotSame([], $this->packages->loaded(), 'its providers are still there');

        $enabled = $this->data($this->enableExtension('scripted', ['http', 'cart:read', 'orders:read', 'customers:read', 'prices:change', 'payments:take']));
        self::assertSame(['enabled', []], [$enabled['state'], $enabled['failures']], 'a manager enables it again after mending it');
    }

    /** Written from the kinds the language has: one added later and registered nowhere fails here, not in a shop. */
    public function testEveryKindTheShopRegistersReachesItsRegistry(): void
    {
        $source = 'extension "scripted" { name: "Scripted", needs: { cart: read, orders: read, customers: read, prices: change, payments: take, email: send } }' . "\non person_erased nothing\n";
        foreach (array_keys(ExtensionDeclarations::REGISTERED) as $kind) {
            $functions = ExtensionDeclarations::kinds()[$kind]['functions'] ?? [];
            $source .= $kind . ' "scripted_' . $kind . '" {' . (['email_part' => ' about: "order";', 'event' => ' says: "X"', 'email' => ' title: "X", subject: "X", pieces: [{ type: "text", text: "X" }]'][$kind] ?? '') . implode('', array_map(static fn(string $name, int $given): string => ' fn ' . $name . '(' . implode(', ', \array_slice(['a', 'b', 'c'], 0, $given)) . ') { return null }', array_keys($functions), $functions)) . " }\n";
        }
        $this->request('PUT', '/addons/extensions/scripted/files/' . rawurlencode('main.ocs'), ['content' => $source], nonce: true);
        $enabled = $this->enableExtension('scripted', ['cart:read', 'orders:read', 'customers:read', 'prices:change', 'payments:take', 'email:send']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));

        $reached = [];
        $registry = self::createStub(Registry::class);
        // A product_block shares the names of the site_blocks, but not their method.
        $methods = [...array_values(array_unique(ExtensionDeclarations::REGISTERED)), 'productBlock'];
        foreach ($methods as $method) {
            $registry->method($method)->willReturnCallback(static function () use (&$reached, $method): void {
                $reached[] = $method;
            });
        }
        $this->registrant->register($registry);

        self::assertSame([], array_diff($methods, $reached));
    }

    /** Enabled by an older version of the shop, with a function this one does not have. */
    public function testWhereARuleCannotStartNoCartIsOrderedWithoutIt(): void
    {
        $this->expectOutputRegex('/WARNING: The extension "scripted" failed \(start\)/');
        $source = 'extension "scripted" { name: "Scripted", needs: { cart: read } }' . "\non person_erased nothing\n" . 'cart_rule "age" { fn check(cart) { return shop.gone.by() } }';
        $tables = $this->tables();
        $this->inTransaction(static fn() => $tables->database()->execute('UPDATE {packages} SET enabled_files = ?, revision = revision + 1 WHERE slug = ?', [json_encode([['main.ocs', $source]]), 'scripted']));
        update_option(OptionRunningExtensions::MARK, 'changed', true);

        $rules = [];
        $registry = self::createStub(Registry::class);
        $registry->method('cartRule')->willReturnCallback(static function (CartRule $rule) use (&$rules): void {
            $rules[] = $rule;
        });
        $this->registrant->register($registry);

        self::assertCount(1, $rules);
        self::assertInstanceOf(FailsClosed::class, $rules[0]);
        self::assertSame('missed_scripted', $rules[0]->id());
        $this->expectException(ProviderUnavailable::class);
        $rules[0]->check(new CheckedCart(null, [], 'EUR'));
    }

    public function testTheOtherContractsAnswerThroughTheirAdapters(): void
    {
        $this->request('PUT', '/addons/extensions/scripted/files/' . rawurlencode('more.ocs'), ['content' => <<<'OCS'
            cart_rule "no_thirteen" {
              fn check(basket) {
                let refusals = []
                for line in basket.lines {
                  if line.quantity == 13 { refusals = refusals|merge([cart.refuse_line(line.id, "Not thirteen of " ~ line.name ~ ".")]) }
                }
                if basket.currency == "XXX" { return [cart.refuse("Not in that currency.")] }
                return refusals
              }
            }
            order_fee "handling" {
              fn fee(query) { return query.subtotal < money("20") ? fee.of("Small order", "2.50") : null }
            }
            price_adjuster "bulk" {
              fn adjust(query) { return query.quantity >= 10 ? query.price * 0.9 : null }
            }
            order_adjuster "loyalty" {
              fn adjust(query) {
                if (query.fields.use_points ?? "") == "1" { return [price.adjustment("Points", "-2.00", null, "200 points")] }
                return query.customer_id == 7 ? [price.adjustment("Loyalty", "-1.00", null, "a regular")] : []
              }
            }
            checkout_field "vat_office" {
              label: "VAT office", kind: choice, section: billing, required: false, choices: { sofia: "Sofia", varna: "Varna" }
              fn check(answer, context) { return context.billing_country == "BG" or answer == "" ? null : "Only for Bulgaria." }
            }
            order_action "ping_warehouse" {
              label: "Ping the warehouse"
              fn available(order) { return order.status == "processing" }
              fn run(order) { return "Pinged for #" ~ order.number ~ " (" ~ order.lines|length ~ " lines)" }
            }
            order_column "warehouse_ref" { label: "Warehouse", fn value(order) { return "W-" ~ order.number } }
            product_column "shelf" { label: "Shelf", fn value(item) { return "S-" ~ item.product_id } }
            order_filter "warehouse_sent" {
              label: "Sent to the warehouse"
              fn find(text) { return text starts with "W-" ? [num(text|slice(2))] : [] }
            }
            email_part "points" { title: "Points", description: "What the order earned", about: "order"; fn pieces(email) { return [{ type: "text", text: "Order " ~ email.order ~ " earned points" }] } }
            home "warehouse_home" {
              fn tiles() { return [home.tile("Pallets", "12", "ready", "orders")] }
              fn needs_you() { return [home.line("A pallet waits", "orders", "info")] }
            }
            assistant_tool "scripted_lookup" {
              title: "Look up a pallet", description: "Where a pallet is.", read_only: true
              input: { type: "object", properties: { pallet: { type: "string" } }, required: ["pallet"] }
              fn run(arguments, call) {
                if arguments.pallet == "none" { fail refused("No such pallet.", { looked: arguments.pallet }) }
                return { pallet: arguments.pallet, bay: 4, by: call.user_id }
              }
            }
            assistant_tool "scripted_count" {
              title: "Count pallets", description: "How many pallets a bay holds.", read_only: true
              input: { bay: text { required: true, help: "The bay's letter" }, limit: number, kinds: choice { of: ["euro", "half"] } }
              fn run(arguments, call) { return { bay: arguments.bay } }
            }
            product_block "shelf_note" {
              title: "Shelf note", description: "Where to find it in the shop."
              fn render(product, settings) { return "<p class='shelf'>" ~ html.escape(product.name) ~ " <script>alert(1)</script></p>" }
            }
            site_block "store_banner" {
              title: "Store banner", description: "A line for every page."
              settings: { heading: text { label: "Heading" }, size: choice { label: "Size", of: { small: "Small", big: "Big" } }, loud: boolean { label: "Loud" } }
              fn render(settings) { return "<p class='banner " ~ (settings.size ?? "small") ~ "'>" ~ html.escape(settings.heading ?? "") ~ "<script>alert(1)</script></p>" }
            }
            mailing_list "crm" {
              name: "The CRM"
              fn subscribe(subscriber) { if subscriber.email ends with "@bounce.example" { fail unavailable("CRM down") } }
              fn unsubscribe(email) { return null }
              fn forget(email) { return null }
            }
            OCS], nonce: true);
        $enabled = $this->enableExtension('scripted', ['http', 'cart:read', 'orders:read', 'customers:read', 'prices:change', 'payments:take']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));

        $rule = $this->provider('no_thirteen');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedCartRule::class, $rule);
        $refusals = $rule->check(new \OrillaCart\Extension\Cart\CheckedCart(null, [new \OrillaCart\Extension\Cart\CheckedLine(3, 10, null, null, 'Lamp', 13, '5.00')], 'EUR'));
        self::assertSame([[3, 'Not thirteen of Lamp.']], array_map(static fn($r): array => [$r->lineId, $r->message], $refusals));

        $fee = $this->provider('handling');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderFee::class, $fee);
        $query = new \OrillaCart\Extension\Checkout\FeeQuery([], '15.00', '0', null, null, 'BG', null, 'EUR');
        self::assertSame(['Small order', '2.5000'], [$fee->fee($query)?->label, $fee->fee($query)?->amount]);
        self::assertNull($fee->fee(new \OrillaCart\Extension\Checkout\FeeQuery([], '25.00', '0', null, null, 'BG', null, 'EUR')));

        $bulk = $this->provider('bulk');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedPriceAdjuster::class, $bulk);
        self::assertSame('9.0000', $bulk->adjust(new \OrillaCart\Extension\Pricing\PriceQuery(1, null, 10, null, '10.00', '10.00', 'EUR')));
        self::assertNull($bulk->adjust(new \OrillaCart\Extension\Pricing\PriceQuery(1, null, 2, null, '10.00', '10.00', 'EUR')));

        $loyalty = $this->provider('loyalty');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderAdjuster::class, $loyalty);
        self::assertSame([['Loyalty', '-1.0000', 'a regular']], array_map(static fn($a): array => [$a->label, $a->amount, $a->reason], $loyalty->adjust(new \OrillaCart\Extension\Pricing\AdjustmentQuery([], 'EUR', 7))));
        self::assertSame([['Points', '-2.0000', '200 points']], array_map(static fn($a): array => [$a->label, $a->amount, $a->reason], $loyalty->adjust(new \OrillaCart\Extension\Pricing\AdjustmentQuery([], 'EUR', null, fields: ['use_points' => '1']))), 'the checkout answers reach the adjuster (PLAN 351)');

        $field = $this->provider('vat_office');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedFieldCheck::class, $field);
        $declared = $field->field();
        self::assertSame(['vat_office', 'VAT office', 'choice', 'billing', ['sofia' => 'Sofia', 'varna' => 'Varna']], [$declared->id, $declared->label, $declared->kind, $declared->section, $declared->choices]);
        $check = $declared->check;
        self::assertNotNull($check);
        self::assertSame('Only for Bulgaria.', $check->check('sofia', new \OrillaCart\Extension\Checkout\FieldContext('a@example.com', 'DE', null, null)));
        self::assertNull($check->check('sofia', new \OrillaCart\Extension\Checkout\FieldContext('a@example.com', 'BG', null, null)));

        $order = new \OrillaCart\Extension\Order\OrderSummary(100, 'processing', new \DateTimeImmutable('2026-11-07'), null, 'ada@example.com', 7, new \OrillaCart\Extension\Order\OrderAddress('Ada', 'L', '1 St', 'Sofia', '1000', 'BG', null, ''), null, [new \OrillaCart\Extension\Order\OrderLine(10, null, null, 'Lamp', 1, '5.00', '5.00', '0.83')], '5.00', '0', '0', '0.83', '5.00', '0', 'EUR', null, null, null, '', []);
        $action = $this->provider('ping_warehouse');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderAction::class, $action);
        self::assertSame(['Ping the warehouse', true, 'Pinged for #100 (1 lines)'], [$action->label(), $action->isAvailable($order), $action->run($order)]);

        $column = $this->provider('warehouse_ref');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedColumn::class, $column);
        self::assertSame(['Warehouse', 'W-100'], [$column->label(), $column->value($order)]);
        $shelf = $this->provider('shelf');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedColumn::class, $shelf);
        self::assertSame('S-10', $shelf->value(new \OrillaCart\Extension\Catalog\ProductItem(10, null, 'Lamp', null, '5.00')));

        $filter = $this->provider('warehouse_sent');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedFilter::class, $filter);
        self::assertSame(['Sent to the warehouse', true, [100], []], [$filter->label(), $filter->searches(), $filter->findOrders('W-100'), $filter->findOrders('nope')]);

        $part = $this->provider('scripted_points');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedEmailPart::class, $part);
        self::assertSame(['Points', 'What the order earned', 'Scripted providers (scripted)'], [$part->title(), $part->description(), $part->addOn()]);
        self::assertSame([\OrillaCart\Extension\Data\ShopRecord::Order], $part->about());
        self::assertSame([['type' => 'text', 'text' => 'Order 12 earned points']], $part->pieces(new \OrillaCart\Extension\Notifications\ShownEmail('order_shipped', 12)));

        $home = $this->provider('warehouse_home');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedHomeContributor::class, $home);
        // Each begins with whose it is, in the shop's words, so none reads as the shop's own (PLAN 969, 975).
        self::assertSame(['Extension “Scripted providers” (scripted): Pallets', '12'], [$home->tiles()[0]->label ?? null, $home->tiles()[0]->value ?? null]);
        self::assertSame(['Extension “Scripted providers” (scripted): A pallet waits', 'info'], [$home->needsYou()[0]->text ?? null, $home->needsYou()[0]->tone ?? null]);

        $banner = $this->provider('store_banner');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedSiteBlock::class, $banner);
        self::assertSame(['Store banner', 'A line for every page.'], [$banner->title(), $banner->description()]);
        self::assertSame([['heading', 'text', 'Heading'], ['size', 'choice', 'Size'], ['loud', 'boolean', 'Loud']], array_map(static fn($s): array => [$s->key, $s->type, $s->label], $banner->settings()));
        self::assertSame(['small' => 'Small', 'big' => 'Big'], $banner->settings()[1]->choices);
        // WordPress 7.2 drops a script's text with its tag; before it the text stayed.
        self::assertMatchesRegularExpression('~^<div class="orillacart-extension" data-orillacart-extension="scripted" style="contain: paint; isolation: isolate"><p class="banner big">Hi &amp; welcome(alert\(1\))?</p></div>$~', $banner->render(['heading' => 'Hi & welcome', 'size' => 'big']), 'cleaned as a post: the script tag goes');

        $tool = $this->provider('scripted_lookup');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedAssistantTool::class, $tool);
        self::assertSame(['scripted_lookup', 'scripted', 'Look up a pallet', true, null, ['pallet']], [$tool->name(), $tool->addOn(), $tool->title(), $tool->readOnly(), $tool->risk(), $tool->inputSchema()['required'] ?? null]);
        $short = $this->provider('scripted_count');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedAssistantTool::class, $short);
        self::assertSame(['type' => 'object', 'properties' => ['bay' => ['type' => 'string', 'description' => 'The bay\'s letter'], 'limit' => ['type' => 'number'], 'kinds' => ['type' => 'string', 'enum' => ['euro', 'half']]], 'required' => ['bay']], $short->inputSchema(), 'the short form of the object fields is a JSON schema (PLAN 372)');
        self::assertSame(['pallet' => 'P1', 'bay' => 4, 'by' => 5], $tool->run(['pallet' => 'P1'], new \OrillaCart\Extension\Assistant\ToolCall(5, null)));
        try {
            $tool->run(['pallet' => 'none'], new \OrillaCart\Extension\Assistant\ToolCall(5, null));
            self::fail('refused');
        } catch (\OrillaCart\Extension\Assistant\ToolRefused $e) {
            self::assertSame(['No such pallet.', ['looked' => 'none']], [$e->getMessage(), $e->details]);
        }

        $block = $this->provider('shelf_note');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedProductBlock::class, $block);
        $html = $block->render(new \OrillaCart\Extension\Storefront\ShownProduct(10, 'Lamp <3', '/lamp', null, '5.00', null, true, 3, null, 0), []);
        self::assertStringContainsString('Lamp &lt;3', $html);
        self::assertStringNotContainsString('<script', $html, 'cleaned as a post is');

        $list = $this->provider('crm');
        self::assertInstanceOf(\OrillaCartExtensions\Packages\Application\Adapters\ScriptedMailingList::class, $list);
        $list->subscribe(new \OrillaCart\Extension\Marketing\Subscriber('ada@example.com', 'Ada', 'L', 'yes', new \DateTimeImmutable(), 'checkout'));
        try {
            $list->subscribe(new \OrillaCart\Extension\Marketing\Subscriber('x@bounce.example', 'X', 'Y', 'yes', new \DateTimeImmutable(), 'checkout'));
            self::fail('unavailable');
        } catch (ProviderUnavailable $e) {
            self::assertStringContainsString('CRM down', $e->getMessage());
        }
        self::assertSame([], $this->packages->package('scripted')->failures, 'none of these counted as a failure');
    }

    private function provider(string $id): \OrillaCartExtensions\Packages\Application\Adapters\ScriptedProvider
    {
        foreach ($this->packages->loaded() as $loaded) {
            foreach ($this->registrant->providers($loaded) as $provider) {
                if ($provider->id() === $id) {
                    return $provider;
                }
            }
        }
        self::fail("No provider {$id}");
    }
}
