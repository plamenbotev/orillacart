<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Application\Dto\PaymentMethodView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Application\Dto\SortPaymentMethods;
use OrillaCart\Payment\Application\Dto\TestPaymentSettings;
use OrillaCart\Payment\Application\PaymentOutcomes;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class PaymentMethodServiceTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
    }

    public function testEveryOldPaymentMethodIsThereAndOffUntilTheShopTurnsItOn(): void
    {
        $methods = $this->shop->paymentMethods->methods();

        self::assertSame(
            [['cash_on_delivery', 'Cash on delivery', false, true], ['bank_transfer', 'Bank transfer', false, true], ['cheque', 'Cheque', false, true], ['stripe', 'Card', false, false], ['paypal', 'PayPal', false, false]],
            array_map(static fn(PaymentMethodView $method): array => [$method->gateway, $method->name, $method->active, $method->notReady === null], $methods),
        );
        self::assertSame(['secret_key', 'sandbox', 'webhook_secret'], array_map(static fn($field): string => $field->key, $methods[3]->fields));
        self::assertSame('https://shop.test/payments/stripe/webhook?key=' . PaymentOutcomes::notificationKey($this->shop->signatures, 'stripe'), $methods[3]->notificationUrl);
        self::assertSame(['client_id', 'client_secret', 'sandbox', 'webhook_id'], array_map(static fn($field): string => $field->key, $methods[4]->fields));
        self::assertSame('https://shop.test/payments/paypal/webhook?key=' . PaymentOutcomes::notificationKey($this->shop->signatures, 'paypal'), $methods[4]->notificationUrl);
    }

    public function testSecretsAreKeptButNeverShown(): void
    {
        $saved = $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'abc', 'client_secret' => 's3cret', 'sandbox' => true]));
        self::assertSame(['client_id' => 'abc', 'client_secret' => '', 'sandbox' => true, 'webhook_id' => ''], $saved->settings);
        self::assertSame(['client_secret'], $saved->secretsSet);
        self::assertNull($saved->notReady);

        // Saving again without the secret keeps it.
        $again = $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'abc', 'client_secret' => '', 'sandbox' => false]));
        self::assertSame(['client_secret'], $again->secretsSet);
        self::assertStringNotContainsString('s3cret', (string) json_encode($again));
    }

    public function testTheyGoInTheOrderGivenAndThoseLeftOutFollowInTheirs(): void
    {
        self::assertSame(['paypal', 'cheque', 'cash_on_delivery', 'bank_transfer', 'stripe'], self::gateways($this->shop->paymentMethods->sort(new SortPaymentMethods(['paypal', 'cheque']))));
        self::assertSame(['bank_transfer', 'paypal', 'cheque', 'cash_on_delivery', 'stripe'], self::gateways($this->shop->paymentMethods->sort(new SortPaymentMethods(['bank_transfer']))));
        self::assertFalse($this->shop->paymentMethods->show('paypal')->active, 'moving one does not turn it on');

        $this->expectException(PaymentMethodNotFound::class);
        $this->shop->paymentMethods->sort(new SortPaymentMethods(['bitcoin']));
    }

    public function testPayPalCannotBeTurnedOnWithoutItsKeys(): void
    {
        try {
            $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'abc']));
            self::fail('no secret');
        } catch (PaymentRuleViolation $e) {
            self::assertSame('orillacart_payment_method_incomplete', $e->errorCode);
        }

        // Off, it can be saved half set up.
        self::assertFalse($this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', false, settings: ['client_id' => 'abc']))->active);
    }

    public function testOnlyTheGatewaysOwnSettingsAreAccepted(): void
    {
        try {
            $this->shop->paymentMethods->update('cheque', new SavePaymentMethod('Cheque', settings: ['iban' => 'BG00']));
            self::fail('cheques have no settings');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_unknown_setting', $e->errorCode);
        }

        $this->expectException(PaymentMethodNotFound::class);
        $this->shop->paymentMethods->update('bitcoin', new SavePaymentMethod('Bitcoin'));
    }

    public function testPayPalIsNotOfferedInCurrenciesItDoesNotTake(): void
    {
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, settings: ['client_id' => 'abc', 'client_secret' => 's']));
        $this->shop->settings->save(new \OrillaCart\Settings\Domain\StoreSettings(new \OrillaCart\Shared\Domain\Currency('BGN'), 2, \OrillaCart\Settings\Domain\WeightUnit::Kilogram, \OrillaCart\Settings\Domain\DimensionUnit::Centimetre));

        self::assertNotNull($this->shop->paymentMethods->show('paypal')->notReady);
    }

    public function testPayPalsKeysAreTriedAtPayPalWithTheSavedSecretWhereTheFormLeftItEmpty(): void
    {
        self::assertTrue($this->shop->paymentMethods->show('paypal')->testable);
        self::assertFalse($this->shop->paymentMethods->show('bank_transfer')->testable);

        $wrong = $this->shop->paymentMethods->test('paypal', new TestPaymentSettings(['client_id' => 'abc', 'client_secret' => 'wrong']));
        self::assertFalse($wrong->works);
        self::assertSame('PayPal refused the credentials (401); check the client ID and secret.', $wrong->problem);

        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', false, settings: ['client_id' => 'abc', 'client_secret' => 's3cret']));
        self::assertTrue($this->shop->paymentMethods->test('paypal', new TestPaymentSettings(['client_id' => 'abc', 'client_secret' => '']))->works, 'the saved secret');
        self::assertSame('Enter the client ID and secret.', $this->shop->paymentMethods->test('paypal', new TestPaymentSettings(['client_id' => '']))->problem);

        $this->expectException(PaymentRuleViolation::class);
        $this->shop->paymentMethods->test('bank_transfer', new TestPaymentSettings());
    }

    /**
     * @param list<PaymentMethodView> $methods
     *
     * @return list<string>
     */
    private static function gateways(array $methods): array
    {
        return array_map(static fn(PaymentMethodView $method): string => $method->gateway, $methods);
    }
}
