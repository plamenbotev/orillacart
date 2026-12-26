<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Settings;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\PaymentMethodView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Application\PaymentOutcomes;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedPaymentGateway;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRefundingGateway;
use OrillaCartExtensions\Packages\Application\Host\PaymentFunctions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/** The guide's payment gateway, run as it is written there against a provider and the shop: what authors copy works. */
final class ScriptedPaymentsTest extends TestCase
{
    /** What the provider answers a refund with, and says of the payment. */
    private int $refundStatus = 200;
    private string $paid = 'open';
    /** @var list<array{json: array<array-key, mixed>, key: string|null}> the refunds asked of it */
    private array $refunds = [];

    public function testTheGuidesRefundIsMadeOnceAndRecorded(): void
    {
        [$shop, $order] = $this->paidOrder();

        $shop->refunds->refund($order, new MakeRefund('4'), 7);

        self::assertCount(1, $this->refunds);
        self::assertSame('done', $shop->refunds->forOrder($order)->refunds[0]->status);
        self::assertSame('4', $shop->orders->order($order)->refundable);
    }

    public function testAGatewayReadsTheHeadersItNamesAndNotTheCallersSignIn(): void
    {
        $script = 'extension "payfast" { name: "PayFast", needs: { payments: take } }
on person_erased fn() { return "nothing" }
            payment_gateway "payfast" {
              name: "PayFast"
              headers: ["x-payfast-signature"]
              fn start(session, settings) { return payment.redirect("https://payfast.example", "R1") }
              fn notified(notification, settings) { return payment.pending(notification.headers|keys|sort|join(",")) }
            }';

        $told = $this->gateway($script)->notified(new Notification(['Cookie' => 'secret', 'Authorization' => 'secret', 'X-Other-Signature' => 'x', 'X-PayFast-Signature' => 's', 'Content-Type' => 'text/plain'], ''), new Settings([]));

        self::assertSame('content-type,x-payfast-signature', $told?->reference);
    }

    public function testARefundTheProviderDidNotAnswerIsTriedAgainAsTheSameOne(): void
    {
        [$shop, $order] = $this->paidOrder();
        $this->refundStatus = 502;
        try {
            $shop->refunds->refund($order, new MakeRefund('4'), 7);
            self::fail('no answer, yet refunded');
        } catch (RuleViolation) {
        }
        $refund = $shop->refunds->forOrder($order)->refunds[0];
        self::assertSame('pending', $refund->status);

        $this->refundStatus = 200;
        $shop->refunds->retry($refund->id, 7);

        self::assertSame('done', $shop->refunds->forOrder($order)->refunds[0]->status);
        self::assertCount(2, $this->refunds);
        self::assertNotNull($this->refunds[0]['key']);
        self::assertSame($this->refunds[0], $this->refunds[1], 'the provider knows it by its key');
    }

    public function testARefundAnsweredAsANotificationTellsOfOneIsMade(): void
    {
        [$shop, $order] = $this->paidOrder(str_replace('payment.refund_done(answer.json.id)', 'payment.refunded(request.reference, answer.json.id, request.amount)', self::guide()));

        $shop->refunds->refund($order, new MakeRefund('4'), 7);

        self::assertSame(['done', '4'], [$shop->refunds->forOrder($order)->refunds[0]->status, $shop->orders->order($order)->refundable]);
    }

    public function testMoneyOfACustomerWhoWentBackAndPaidAfterAllIsTheOrders(): void
    {
        [$shop, $order] = $this->order(self::guide());
        $shop->outcomes->returned('payfast', PaymentOutcomes::returnQuery($shop->signatures, 'payfast', 1, $shop->clock->now()), cancelled: true);
        self::assertNull($shop->orders->order($order)->paidAt);

        $this->paid = 'paid';
        $this->notify($shop, ['type' => 'payment.succeeded', 'session' => $shop->paymentRecords->ofOrder($order)[0]->reference(), 'transaction' => 'T1', 'amount' => '8.00', 'currency' => 'EUR']);

        self::assertNotNull($shop->orders->order($order)->paidAt);
    }

    public function testARefundOfAPaymentThatNeverPaidLeavesTheOrderAsAnotherPaidIt(): void
    {
        [$shop, $order] = $this->order(str_replace('return payment.completed(event.session, event.transaction, money(event.amount), event.currency)', 'return payment.refunded(event.session, "X1", money(event.amount), event.currency)', self::guide()));
        $reference = $shop->paymentRecords->ofOrder($order)[0]->reference();
        $card = new Payment($order, 'stripe', Money::of('8'), 'EUR', $shop->clock->now());
        $shop->transactions->run(static function () use ($card, $shop): void {
            $card->complete('pi_CARD', $shop->clock->now());
            $shop->paymentRecords->save($card);
        });
        $shop->orderPayments->markPaid($order, 'pi_CARD', amount: '8');

        $this->notify($shop, ['type' => 'payment.succeeded', 'session' => $reference, 'amount' => '8.00', 'currency' => 'EUR']);

        $after = $shop->orders->order($order);
        self::assertSame(['processing', '8'], [$after->status, $after->refundable]);
        self::assertStringContainsString('for a payment the shop has not seen paid', (string) $after->attention);
    }

    /** The rest of the shop's payment methods are offered, and the payments screen says what is wrong with this one. */
    public function testAGatewayThatCannotSayWhetherItIsReadyIsNotOfferedAndTakesNoOtherWithIt(): void
    {
        foreach (['fail error("broken")', 'return [{ a: 1 }]', 'return 1 / 0'] as $broken) {
            $shop = new TestShop(gateways: [$this->gateway(str_replace('payment_gateway "payfast" {', "payment_gateway \"payfast\" {\n  fn not_ready(settings, currency, decimals) { {$broken} }\n", self::guide()))]);
            $shop->paymentMethods->update('payfast', new SavePaymentMethod('PayFast', true, settings: ['merchant' => 'm', 'api_key' => 'k', 'webhook_secret' => 'w']));
            $shop->paymentMethods->update('cash_on_delivery', new SavePaymentMethod('Cash', true));

            self::assertSame(['cash_on_delivery'], array_column($shop->paymentOptions->available('BG', 'EUR'), 'gateway'), $broken);
            $view = array_find($shop->paymentMethods->methods(), static fn(PaymentMethodView $view): bool => $view->gateway === 'payfast');
            self::assertStringContainsString('could not say whether it is ready', (string) $view?->notReady, $broken);
        }
    }

    public function testACustomerComesBackToTheirReceiptThoughTheGatewayCannotSayFromWhichPayment(): void
    {
        [$shop, $order] = $this->order(str_replace('return back.query.session_id', 'return { a: 1 }', self::guide()));

        $to = $shop->outcomes->returned('payfast', PaymentOutcomes::returnQuery($shop->signatures, 'payfast', 1, $shop->clock->now()), cancelled: false);

        self::assertStringContainsString((string) $order, $to);
        self::assertNull($shop->orders->order($order)->paidAt);
    }

    /** @return array{TestShop, int} */
    private function paidOrder(?string $script = null): array
    {
        [$shop, $order] = $this->order($script ?? self::guide());
        $this->paid = 'paid';
        $shop->clock->modify('+20 minutes');
        $shop->outcomes->reconcile();
        self::assertSame('T1', $shop->orders->order($order)->transactionId);

        return [$shop, $order];
    }

    /** @return array{TestShop, int} */
    private function order(string $script): array
    {
        $shop = new TestShop(gateways: [$this->gateway($script)]);
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('8', 'virtual'));
        $shop->paymentMethods->update('payfast', new SavePaymentMethod('PayFast', true, settings: ['merchant' => 'm', 'api_key' => 'k', 'webhook_secret' => 'w']));
        $owner = new CartOwner($shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        $address = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');

        return [$shop, $shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $address, payment: 'payfast'))->number];
    }

    /** @param array<string, mixed> $event */
    private function notify(TestShop $shop, array $event): void
    {
        $body = json_encode($event, \JSON_THROW_ON_ERROR);
        $shop->outcomes->notified('payfast', new Notification(['payfast-timestamp' => '1', 'payfast-signature' => hash_hmac('sha256', '1.' . $body, 'w')], $body, ['key' => PaymentOutcomes::notificationKey($shop->signatures, 'payfast')]));
    }

    private static function guide(): string
    {
        self::assertSame(1, preg_match('/```\n(payment_gateway "payfast" \{.*?\n\})\n```/s', (string) file_get_contents(\dirname(__DIR__, 3) . '/docs/extension-scripts-guide.md'), $found));

        return "extension \"payfast\" { name: \"PayFast\", needs: { payments: take, http: [\"api.payfast.example\"] } }\non person_erased fn() { return \"nothing\" }\n{$found[1]}\n";
    }

    private function gateway(string $script): ScriptedPaymentGateway
    {
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            ...new PaymentFunctions()->functions(),
            ...new CryptoFunctions()->functions(),
            new HostFunction('http.get', fn(Context $c, mixed $url, mixed $options = []): array => self::answer(200, ['status' => $this->paid, 'transaction' => 'T1', 'amount' => '8.00', 'currency' => 'EUR']), 1, 2, 'x', 'http', HostFunction::HTTP),
            new HostFunction('http.post', fn(Context $c, mixed $url, mixed $options = []): array => $this->post(\is_string($url) ? $url : '', \is_array($options) ? $options : []), 1, 2, 'x', 'http', HostFunction::HTTP),
        ]);
        $clock = new NativeClock();
        $packages = new InMemoryPackageRepository();
        $transactions = new ImmediateTransactions();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($packages, $scripts, $clock, new NullLogger(), $transactions, settingRules: PlainSettingRules::make());
        self::assertSame([], $scripts->compile($script, 'payfast')->findings);
        $package = new Package('payfast', 'PayFast', $clock->now());
        $package->write('main.ocs', $script, $clock->now());
        $package->enable(['http', 'payments:take'], ['http', 'payments:take'], $clock->now());
        $transactions->run(static fn() => $packages->save($package));
        $loaded = $service->loaded()[0];
        $declaration = array_find($loaded->manifest->all(), static fn(array $found): bool => $found['kind'] === 'payment_gateway');
        self::assertNotNull($declaration);

        return new ScriptedRefundingGateway($loaded, $declaration, new ScriptRunner($scripts, $service, new NullLogger(), $transactions, $clock));
    }

    /**
     * @param array<array-key, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function post(string $url, array $options): array
    {
        if (!str_ends_with($url, '/refunds')) {
            return self::answer(201, ['id' => 'cs_1', 'url' => 'https://api.payfast.example/pay']);
        }
        $headers = \is_array($options['headers'] ?? null) ? $options['headers'] : [];
        $this->refunds[] = ['json' => \is_array($options['json'] ?? null) ? $options['json'] : [], 'key' => \is_string($headers['Idempotency-Key'] ?? null) ? $headers['Idempotency-Key'] : null];

        return self::answer($this->refundStatus, $this->refundStatus === 200 ? ['id' => 'PF-R-1'] : null);
    }

    /** @return array<string, mixed> */
    private static function answer(int $status, mixed $json): array
    {
        return ['status' => $status, 'headers' => [], 'body' => '', 'json' => $json, 'truncated' => false];
    }
}
