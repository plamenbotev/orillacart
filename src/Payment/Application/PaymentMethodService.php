<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Extension\Payment\HandlesNotifications;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\TestsSettings;
use OrillaCart\Payment\Application\Dto\PaymentMethodView;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Application\Dto\SortPaymentMethods;
use OrillaCart\Payment\Application\Dto\TestPaymentSettings;
use OrillaCart\Payment\Domain\PaymentMethod;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentMethodTexts;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\HeldSettings;
use OrillaCart\Shared\Extension\SettingsTestView;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\TranslationPackages;
use OrillaCart\Translations\Domain\TranslationRuleViolation;

/**
 * Use cases for payment methods, as the Payments admin screen runs them. Every gateway has a method; one the
 * shop never set up is off, under the gateway's own name.
 */
final readonly class PaymentMethodService
{
    public function __construct(
        private PaymentMethodRepository $methods,
        private Gateways $gateways,
        private SettingsService $shop,
        private PaymentUrls $urls,
        private ContentTranslations $translations,
        private Transactions $transactions,
        private TranslationPackages $packages,
    ) {}

    /**
     * @return list<PaymentMethodView> by position
     */
    public function methods(): array
    {
        $views = array_map(fn(PaymentGateway $gateway): PaymentMethodView => $this->view($gateway, $this->method($gateway)), $this->gateways->all());
        usort($views, static fn(PaymentMethodView $a, PaymentMethodView $b): int => [$a->position, $a->gateway] <=> [$b->position, $b->gateway]);

        return $views;
    }

    /**
     * @throws PaymentMethodNotFound for an unknown gateway
     */
    public function show(string $gateway): PaymentMethodView
    {
        $found = $this->gateways->get($gateway);

        return $this->view($found, $this->method($found));
    }

    /**
     * @throws PaymentMethodNotFound for an unknown gateway
     * @throws RuleViolation        for unknown settings or values of the wrong kind
     * @throws PaymentRuleViolation for a method turned on without its required settings
     * @throws TranslationRuleViolation
     */
    public function update(string $gateway, SavePaymentMethod $command): PaymentMethodView
    {
        $found = $this->gateways->get($gateway);
        $texts = $command->translations === null ? [] : $this->translations->check(PaymentMethodTranslations::TYPE, $command->translations);
        $method = $this->method($found);
        $settings = SettingValues::accept($found->settings(), self::saved($found, $method)->all(), $command->settings, $found->defaultName());
        $missing = $command->active ? new Settings($settings)->missing($found->settings()) : null;
        if ($missing !== null) {
            throw new PaymentRuleViolation('%1$s needs "%2$s" before it can be turned on.', 'orillacart_payment_method_incomplete', values: [$command->name, $missing->label]);
        }
        $method->change($command->name, $command->active, $command->position ?? $method->position(), $command->countries, new PaymentMethodTexts($command->instructions, $command->receiptNote), $settings);
        $method->holdSettingsFor(HeldSettings::holder($found));
        $method->chargeFee(Money::of($command->fee), $command->feePercent, $command->feeLabel);
        // The method and its words' translations together, or neither; a new method has its id once saved.
        $this->transactions->run(function () use ($method, $texts): void {
            $this->methods->save($method);
            $this->translations->write(PaymentMethodTranslations::TYPE, $method->id() ?? 0, $texts);
        });
        $this->packages->changed(PaymentMethodPackages::KIND, $method->id() ?? 0);

        return $this->view($found, $method);
    }

    /**
     * Puts them in the order given; those it leaves out follow, in theirs.
     *
     * @return list<PaymentMethodView> by position
     *
     * @throws PaymentMethodNotFound for an unknown gateway
     */
    public function sort(SortPaymentMethods $command): array
    {
        foreach ($command->gateways as $gateway) {
            $this->gateways->get($gateway);
        }
        $now = array_map(static fn(PaymentMethodView $method): string => $method->gateway, $this->methods());
        $this->transactions->run(function () use ($command, $now): void {
            foreach ([...$command->gateways, ...array_values(array_diff($now, $command->gateways))] as $index => $gateway) {
                $method = $this->method($this->gateways->get($gateway));
                if ($method->position() !== $index + 1) {
                    $method->moveTo($index + 1);
                    $this->methods->save($method);
                }
            }
        });

        return $this->methods();
    }

    /**
     * Tries the settings at the provider, for a gateway that can (TestsSettings); nothing is saved.
     *
     * @throws PaymentRuleViolation for a gateway that cannot test its settings, or settings that are not valid
     */
    public function test(string $gateway, TestPaymentSettings $command): SettingsTestView
    {
        $found = $this->gateways->get($gateway);
        if (!$found instanceof TestsSettings) {
            throw new PaymentRuleViolation('%s cannot test its settings.', 'orillacart_payment_method_untestable', values: [$found->defaultName()]);
        }
        $settings = SettingValues::accept($found->settings(), self::saved($found, $this->method($found))->all(), $command->settings, $found->defaultName());
        $problem = $found->test(new Settings($settings));

        return new SettingsTestView($problem === null, $problem);
    }

    /** Extension\SavedSettings::forget(), for the ways to pay. */
    public function forgetSettingsOf(string $holder): void
    {
        $this->transactions->run(function () use ($holder): void {
            foreach ($this->methods->all() as $method) {
                if ($method->settingsHolder() === $holder) {
                    $method->forgetSettings();
                    $this->methods->save($method);
                }
            }
        });
    }

    private static function saved(PaymentGateway $gateway, PaymentMethod $method): Settings
    {
        return Gateways::settings($gateway, $method) ?? new Settings([]);
    }

    private function method(PaymentGateway $gateway): PaymentMethod
    {
        return $this->methods->findByGateway($gateway->id())
            ?? new PaymentMethod($gateway->id(), $gateway->defaultName(), false, $this->gateways->defaultPosition($gateway->id()));
    }

    private function view(PaymentGateway $gateway, PaymentMethod $method): PaymentMethodView
    {
        $saved = self::saved($gateway, $method);
        [$settings, $secretsSet] = SettingValues::shown($gateway->settings(), $saved->all());

        return new PaymentMethodView(
            $gateway->id(),
            $method->name(),
            $method->isActive() && Gateways::settings($gateway, $method) !== null,
            $method->position(),
            $method->countries(),
            $method->instructions(),
            $method->receiptNote(),
            $settings,
            $secretsSet,
            $gateway->settings(),
            $this->gateways->notReady($gateway, $saved, $this->shop->current()->currency, $this->shop->current()->priceDecimals),
            $gateway instanceof HandlesNotifications ? $this->urls->notificationUrl($gateway->id()) : null,
            (string) $method->fee(),
            $method->feePercent(),
            $method->feeLabel() === $method->name() ? '' : $method->feeLabel(),
            $gateway instanceof TestsSettings,
            $method->id() === null ? [] : $this->translations->of(PaymentMethodTranslations::TYPE, [$method->id()])[$method->id()] ?? [],
        );
    }
}
