<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Payment\AnswersNotifications;
use OrillaCart\Extension\Payment\ConfirmsNotifications;
use OrillaCart\Extension\Payment\HandlesReturns;
use OrillaCart\Extension\Payment\InvalidNotification;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\PaymentReturn;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\SettingsHolder;
use OrillaCartExtensions\Packages\Application\Dto\RunTerms;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Application\RequestHeaders;

/**
 * A `payment_gateway "id" { … }` declaration as the shop's payment contract. Its functions: `start(session,
 * settings)` (required), `not_ready(settings, currency, decimals)`, `reference(return)`, `returned(reference,
 * return, settings)`, `notified(notification, settings)`, `check(reference, transaction_id, settings)`; with a
 * `refund` function it is a ScriptedRefundingGateway. Its notifications are not taken at their word
 * (ConfirmsNotifications): they come to an address with the shop's key, and money they tell of is asked about
 * with `check` before it settles the payment. `answers` is the text its provider wants for one received.
 */
class ScriptedPaymentGateway extends ScriptedProvider implements PaymentGateway, HandlesReturns, ConfirmsNotifications, AnswersNotifications, SettingsHolder
{
    public function defaultName(): string
    {
        return $this->title();
    }

    public function notReady(Settings $settings, string $currency, int $decimals): ?string
    {
        if (!$this->has('not_ready')) {
            return $this->missingSetting($settings);
        }
        try {
            return $this->call('not_ready', [$settings, $currency, $decimals], static fn(mixed $answer): ?string => $answer === false ? null : Values::optionalText($answer));
        } catch (HandlerFailed $e) {
            return $e->getMessage();
        }
    }

    public function start(PaymentSession $session, Settings $settings): PaymentStart
    {
        try {
            return $this->call('start', [Values::session($session), $settings], self::one(PaymentStart::class, 'start'));
        } catch (HandlerFailed $e) {
            // Refused: the provider will not take this payment; the shop tells the customer as it does for any gateway.
            throw new \OrillaCart\Extension\ProviderUnavailable($this->title(), $e->getMessage(), $e);
        }
    }

    public function reference(PaymentReturn $return): ?string
    {
        if (!$this->has('reference')) {
            $reference = $return->query['reference'] ?? null;

            return \is_string($reference) && $reference !== '' ? $reference : null;
        }
        try {
            return $this->call('reference', [Values::paymentReturn($return)], Values::optionalText(...));
        } catch (HandlerFailed) {
            return null;
        }
    }

    public function returned(string $reference, PaymentReturn $return, Settings $settings): PaymentOutcome
    {
        if (!$this->has('returned')) {
            return PaymentOutcome::pending($reference);
        }
        try {
            return $this->call('returned', [$reference, Values::paymentReturn($return), $settings], self::one(PaymentOutcome::class, 'returned'));
        } catch (HandlerFailed) {
            return PaymentOutcome::failed($reference);
        }
    }

    public function notified(Notification $notification, Settings $settings): ?PaymentOutcome
    {
        if (!$this->has('notified')) {
            return null;
        }
        try {
            return $this->call('notified', [Values::notification($notification, RequestHeaders::named($this->declaration)), $settings], self::oneOrNone(PaymentOutcome::class, 'notified'));
        } catch (HandlerFailed $e) {
            throw new InvalidNotification($e->getMessage(), 0, $e);
        }
    }

    public function notificationAnswer(): ?string
    {
        $answer = $this->declaration['props']['answers'] ?? null;

        return \is_string($answer) && $answer !== '' ? $answer : null;
    }

    public function check(string $reference, ?string $transactionId, Settings $settings): PaymentOutcome
    {
        if (!$this->has('check')) {
            return PaymentOutcome::pending($reference);
        }
        try {
            return $this->call('check', [$reference, $transactionId, $settings], self::one(PaymentOutcome::class, 'check'));
        } catch (HandlerFailed) {
            return PaymentOutcome::pending($reference);
        }
    }

    protected function call(string $function, array $args, \Closure $read, RunTerms $terms = new RunTerms(takesPayment: true)): mixed
    {
        return parent::call($function, $args, $read, $terms);
    }
}
