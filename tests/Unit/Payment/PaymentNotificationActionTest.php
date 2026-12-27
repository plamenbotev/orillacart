<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Extension\Payment\AnswersNotifications;
use OrillaCart\Extension\Payment\InvalidNotification;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Settings;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Http\PaymentNotificationAction;
use OrillaCart\Payment\Http\PaymentPostBackAction;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\FileResponder;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Output\RedirectResponder;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class PaymentNotificationActionTest extends TestCase
{
    public function testAFloodOfWebhooksFromOneAddressIsTurnedAwayBeforeAnyGatewayWorks(): void
    {
        $shop = new TestShop();
        $shop->content->add(20, 'E-book');
        $shop->products->save(20, new SaveProduct('8', 'virtual'));
        $shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'webhook_id' => 'WH-1']));
        $shop->rateLimiter->limits['payment_notifications'] = 2;
        $psr17 = new Psr17Factory();
        $action = new PaymentNotificationAction($shop->outcomes, new JsonResponder(new SerializerFactory()->create(), $psr17, $psr17), $shop->rateLimiter, new FileResponder($psr17, $psr17));
        $request = new ServerRequest('POST', '/payments/paypal/webhook', [], '{}', serverParams: ['REMOTE_ADDR' => '203.0.113.7'])->withAttribute('gateway', 'paypal');

        $statuses = [];
        for ($i = 0; $i < 3; ++$i) {
            try {
                $statuses[] = $action->handle($request)->getStatusCode();
            } catch (HttpException $e) {
                $statuses[] = $e->status;
            }
        }

        self::assertSame([400, 400, 429], $statuses);
        self::assertCount(2, array_filter($shop->logger->records, static fn(array $record): bool => str_starts_with($record['message'], 'A PayPal webhook was refused')), 'the third never reached the gateway');
    }

    public function testAProviderThatWantsATextOfItsOwnGetsItOnlyForANotificationThatHeld(): void
    {
        self::assertSame([200, 'text/plain; charset=utf-8', 'OK'], self::answered('OK', 'good'));
        self::assertSame(400, self::answered('OK', 'forged')[0]);
        self::assertSame([200, 'application/json; charset=utf-8', '{"received":true}'], self::answered(null, 'good'));
        foreach (["OK\n", '', str_repeat('a', 201), "\u{202e}OK"] as $noLine) {
            self::assertSame('{"received":true}', self::answered($noLine, 'good')[2], 'no line of plain text is not sent');
        }
    }

    public function testACustomerPostedBackIsSentOnToTheSameAddressAndTheFieldsAreLeft(): void
    {
        $shop = new TestShop();
        $shop->rateLimiter->limits['payment_notifications'] = 1;
        $action = new PaymentPostBackAction(new RedirectResponder(new Psr17Factory()), $shop->rateLimiter);
        $request = new ServerRequest('POST', 'https://shop.test/payments/mypos/return?payment=1&day=2&sig=3', [], 'payment=9&Amount=1', serverParams: ['REMOTE_ADDR' => '203.0.113.7']);

        $answer = $action->handle($request);
        self::assertSame([303, 'https://shop.test/payments/mypos/return?payment=1&day=2&sig=3'], [$answer->getStatusCode(), $answer->getHeaderLine('Location')]);

        $this->expectException(HttpException::class);
        $action->handle($request);
    }

    /** @return array{int, string, string} the status, the content type and the body */
    private static function answered(?string $text, string $body): array
    {
        $gateway = new class ($text) implements PaymentGateway, AnswersNotifications {
            public function __construct(private readonly ?string $text) {}

            public function id(): string
            {
                return 'oldbank';
            }

            public function defaultName(): string
            {
                return 'Old bank';
            }

            public function settings(): array
            {
                return [];
            }

            public function notReady(Settings $settings, string $currency, int $decimals): ?string
            {
                return null;
            }

            public function start(PaymentSession $session, Settings $settings): PaymentStart
            {
                return PaymentStart::offline();
            }

            public function notified(Notification $notification, Settings $settings): ?PaymentOutcome
            {
                return $notification->body === 'good' ? null : throw new InvalidNotification('forged');
            }

            public function notificationAnswer(): ?string
            {
                return $this->text;
            }
        };
        $shop = new TestShop(gateways: [$gateway]);
        $psr17 = new Psr17Factory();
        $action = new PaymentNotificationAction($shop->outcomes, new JsonResponder(new SerializerFactory()->create(), $psr17, $psr17), $shop->rateLimiter, new FileResponder($psr17, $psr17));
        $answer = $action->handle(new ServerRequest('POST', '/payments/oldbank/webhook', [], $body, serverParams: ['REMOTE_ADDR' => '203.0.113.7'])->withAttribute('gateway', 'oldbank'));

        return [$answer->getStatusCode(), $answer->getHeaderLine('Content-Type'), (string) $answer->getBody()];
    }
}
