<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\SettingsHolder;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Application\Gateways;
use OrillaCart\Platform\WordPress\Extensions\AddOnSavedSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** The settings saved for a way to pay are given to the one they were entered for, and to no other of its id. */
final class HeldPaymentSettingsTest extends TestCase
{
    public function testAnotherOfTheSameIdFindsNoSettingsAndIsOff(): void
    {
        $shop = new TestShop(gateways: [$this->gateway('acme:first')]);
        $shop->paymentMethods->update('payfast', new SavePaymentMethod('PayFast', true, settings: ['key' => 'sk_live_1']));
        $saved = $shop->paymentMethodRecords->findByGateway('payfast');

        self::assertSame(['key' => 'sk_live_1'], Gateways::settings($this->gateway('acme:first'), $saved)?->all());
        self::assertTrue($shop->paymentOptions->isAvailable('payfast', 'BG', 'EUR'));
        foreach (['acme:second', null] as $other) {
            self::assertNull(Gateways::settings($this->gateway($other), $saved));
        }
        self::assertSame([], Gateways::settings($this->gateway('acme:first', 'another_key'), $saved)?->all(), 'only what it declares');
    }

    public function testWhatIsForgottenLeavesTheMethodOffAndTheOthersAsTheyWere(): void
    {
        $shop = new TestShop(gateways: [$this->gateway('acme:first')]);
        $shop->paymentMethods->update('payfast', new SavePaymentMethod('PayFast', true, settings: ['key' => 'sk_live_1']));
        $shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $forgets = new AddOnSavedSettings($shop->paymentMethods, $shop->carriers, $shop->newsletter, $shop->transactions);

        $forgets->forget('acme:second');
        self::assertTrue($shop->paymentMethods->show('payfast')->active);
        $forgets->forget('acme:first');

        $left = $shop->paymentMethods->show('payfast');
        self::assertSame([false, [], 'PayFast'], [$left->active, $left->secretsSet, $left->name]);
        self::assertSame([], $shop->paymentMethodRecords->findByGateway('payfast')?->settings());
        self::assertTrue($shop->paymentMethods->show('bank_transfer')->active);
        $this->expectException(\LogicException::class);
        $forgets->forget('');
    }

    private function gateway(?string $holder, string $key = 'key'): PaymentGateway
    {
        if ($holder === null) {
            return new class implements PaymentGateway {
                public function id(): string
                {
                    return 'payfast';
                }

                public function defaultName(): string
                {
                    return 'PayFast';
                }

                public function settings(): array
                {
                    return [new Setting('key', 'Key', Setting::SECRET)];
                }

                public function notReady(Settings $settings, string $currency, int $decimals): ?string
                {
                    return null;
                }

                public function start(PaymentSession $session, Settings $settings): PaymentStart
                {
                    throw new \LogicException('Not started here.');
                }
            };
        }

        return new class ($holder, $key) implements PaymentGateway, SettingsHolder {
            public function __construct(private readonly string $holder, private readonly string $key) {}

            public function settingsHolder(): string
            {
                return $this->holder;
            }

            public function id(): string
            {
                return 'payfast';
            }

            public function defaultName(): string
            {
                return 'PayFast';
            }

            public function settings(): array
            {
                return [new Setting($this->key, 'Key', Setting::SECRET)];
            }

            public function notReady(Settings $settings, string $currency, int $decimals): ?string
            {
                return null;
            }

            public function start(PaymentSession $session, Settings $settings): PaymentStart
            {
                throw new \LogicException('Not started here.');
            }
        };
    }
}
