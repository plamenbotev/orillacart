<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Extension\Payment\ClosesPayments;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Ordering\Application\Dto\TaxLineView;
use OrillaCart\Payment\Application\Dto\PaymentForm;
use OrillaCart\Payment\Application\Dto\PaymentStartView;
use OrillaCart\Payment\Application\Dto\StartPayment;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\View\MoneyText;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Starting payments for placed orders. How they end arrives later, from the provider, as payment events.
 */
final readonly class Payments
{
    public function __construct(
        private PaymentRepository $payments,
        private PaymentMethodRepository $methods,
        private Gateways $gateways,
        private PaymentUrls $urls,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Transactions $transactions,
        private Translations $translations,
        private MoneyText $money,
        private PaymentForms $forms,
    ) {}

    /**
     * @throws PaymentMethodNotFound      for a method that is not set up
     * @throws PaymentProviderUnavailable when the provider cannot start it; the payment is then failed
     */
    public function start(StartPayment $command): PaymentStartView
    {
        $method = $this->methods->findByGateway($command->gateway) ?? throw new PaymentMethodNotFound($command->gateway);
        $gateway = $this->gateways->get($command->gateway);
        $settings = Gateways::settings($gateway, $method) ?? throw new PaymentMethodNotFound($command->gateway);
        $this->closeOpen($command->orderId);

        $payment = new Payment($command->orderId, $command->gateway, Money::of($command->amount), $command->currency, $this->clock->now(), PaymentAccount::of($gateway, $settings));
        // Kept before the provider is asked, and what it answered kept after: never a transaction open while it is.
        $this->keep($payment);

        try {
            $start = $gateway->start(new PaymentSession(
                $payment->id(),
                $command->orderNumber,
                (string) $payment->amount(),
                $command->currency,
                $this->urls->returnUrl($gateway->id(), $payment->id()),
                $this->urls->cancelUrl($gateway->id(), $payment->id()),
                $this->urls->notificationUrl($gateway->id()),
                $command->items,
                $command->breakdown,
                $command->shipTo,
                $command->email,
                $command->payBy,
                $this->includedTax($command),
            ), $settings);
        } catch (ProviderUnavailable $e) {
            $payment->fail(null, $this->clock->now());
            $this->keep($payment);

            throw new PaymentProviderUnavailable($e->provider, $e->getMessage(), $e);
        } catch (\Throwable $e) {
            // An add-on's gateway that broke: to the customer, as a provider that is not there.
            $this->logger->error('Payment method {gateway} failed to start the payment of order {order}: {message}', ['gateway' => $gateway->id(), 'order' => $command->orderId, 'message' => $e->getMessage(), 'exception' => $e]);
            $payment->fail(null, $this->clock->now());
            $this->keep($payment);

            throw new PaymentProviderUnavailable($method->name(), $e->getMessage(), $e);
        }

        if ($start->redirectUrl !== null && !self::isHttps($start->redirectUrl)) {
            // The customer's browser goes where it says: never a script, never in the clear.
            $this->logger->error('Payment method {gateway} sent the payment of order {order} to an address that is not https: {url}', ['gateway' => $gateway->id(), 'order' => $command->orderId, 'url' => (string) (parse_url($start->redirectUrl, \PHP_URL_SCHEME) ?? '') . '://' . (string) (parse_url($start->redirectUrl, \PHP_URL_HOST) ?? '')]);
            $payment->fail(null, $this->clock->now());
            $this->keep($payment);

            throw new PaymentProviderUnavailable($method->name(), 'The payment method gave an address that is not https.');
        }
        if ($start->reference !== null) {
            $payment->refer($start->reference);
            $this->keep($payment);
        }

        $url = $start->redirectUrl;
        $missing = false;
        if ($url !== null && $start->fields !== null) {
            // The provider already opened the payment. A local failure must not undo the order or lose the reference.
            try {
                $url = $this->forms->keep(new PaymentForm($url, $start->fields));
            } catch (\Throwable) {
                // A cache can throw instead of returning false. Its error can contain the form's values.
                $url = null;
            }
            $missing = $url === null;
            if ($missing) {
                $this->markMissingForm($payment->id());
                $this->logger->warning('The shop could not keep the form for payment {payment} of order {order}.', ['payment' => $payment->id(), 'order' => $payment->orderId()]);
            }
        }

        return new PaymentStartView($payment->id(), $url, $missing);
    }

    /** A notification may have settled the payment while the form was being saved. */
    private function markMissingForm(int $id): void
    {
        $this->transactions->run(function () use ($id): void {
            $payment = $this->payments->find($id, true);
            if ($payment !== null && !$payment->isSettled()) {
                $payment->formNotSaved();
                $this->payments->save($payment);
            }
        });
    }

    /**
     * An order has one payment the customer may still finish (PLAN 1007): the ones it had are closed at their
     * provider before another starts, so a customer who left one open and pays again is not charged twice. None
     * starts while one may have taken the money, or its provider cannot be asked. One whose gateway cannot close
     * it is left, except when the shop lost the form: then the customer cannot finish that attempt from the
     * receipt and the shop must check it before offering a replacement.
     *
     * @throws PaymentRuleViolation       when an earlier payment was paid, or may have been
     * @throws PaymentProviderUnavailable when its provider cannot be asked now
     */
    public function closeOpen(int $orderId): void
    {
        foreach ($this->payments->ofOrder($orderId) as $open) {
            $reference = $open->reference();
            if ($open->isSettled() || $reference === null) {
                continue;
            }
            $closer = $this->closer($open);
            if ($closer === null || PaymentAccount::left($open, $closer[0], $closer[1])) {
                if ($open->waitsWithoutForm()) {
                    throw new PaymentRuleViolation('The shop could not check the earlier payment. Contact the shop about this order before paying again.', 'orillacart_earlier_payment_open');
                }
                continue;
            }
            [$gateway, $settings] = $closer;
            try {
                $closed = $gateway->close($reference, $settings);
            } catch (ProviderUnavailable $e) {
                throw new PaymentProviderUnavailable($e->provider, $e->getMessage(), $e);
            } catch (\Throwable $e) {
                // An add-on's gateway that broke: whether the payment can still be made is not known.
                $this->logger->error('Payment method {gateway} failed to close payment {payment} of order {order}: {message}', ['gateway' => $open->gateway(), 'payment' => $open->id(), 'order' => $orderId, 'message' => $e->getMessage(), 'exception' => $e]);

                throw new PaymentProviderUnavailable($this->methods->findByGateway($open->gateway())?->name() ?? $gateway->defaultName(), $e->getMessage(), $e);
            }
            if (!$closed || !$this->cancelled($open->id())) {
                throw new PaymentRuleViolation('The payment started before for this order may have gone through. Look at the order in a few minutes: if it still waits for payment, pay it then.', 'orillacart_earlier_payment_open');
            }
        }
    }

    /** @return array{ClosesPayments, Settings}|null */
    private function closer(Payment $payment): ?array
    {
        try {
            $gateway = $this->gateways->get($payment->gateway());
        } catch (PaymentMethodNotFound) {
            return null;
        }

        if (!$gateway instanceof ClosesPayments) {
            return null;
        }
        $settings = Gateways::settings($gateway, $this->methods->findByGateway($payment->gateway()));
        if ($settings === null && $payment->waitsWithoutForm()) {
            return null;
        }

        return [$gateway, $settings ?? new Settings([])];
    }

    /** For the receipt: null when no form was lost, otherwise whether paying again can close the earlier attempt. */
    public function canRetryMissingForm(int $orderId): ?bool
    {
        foreach ($this->payments->ofOrder($orderId) as $payment) {
            if ($payment->waitsWithoutForm()) {
                return $this->closer($payment) !== null;
            }
        }

        return null;
    }

    /** "Including VAT (20%): €1.72", a rate after the other; null when the amount holds no tax to name. */
    private function includedTax(StartPayment $command): ?string
    {
        $words = array_map(fn(TaxLineView $tax): string => $this->translations->text(Text::of('Including %1$s (%2$s%%): %3$s', $tax->name, $tax->percent, $this->money->text(Money::of($tax->amount), $command->currency))), $command->includedTaxes);

        return $words === [] ? null : implode(' · ', $words);
    }

    /**
     * Cancels a payment its provider closed, read again under its lock: the copy read before the provider was
     * asked may be older than the row, as when the customer's return completed it meanwhile.
     *
     * @return bool false when it was paid meanwhile, so another must not start; true when it is cancelled, or ended
     *              unpaid before
     */
    private function cancelled(int $paymentId): bool
    {
        return $this->transactions->run(function () use ($paymentId): bool {
            $payment = $this->payments->find($paymentId, true);
            if ($payment === null || $payment->endedUnpaid()) {
                return true;
            }
            if ($payment->isSettled() || $payment->isHeld()) {
                return false;
            }
            $payment->cancel($this->clock->now());
            $this->payments->save($payment);

            return true;
        });
    }

    /** Saves the payment in a transaction of its own, between calls to its provider. */
    private function keep(Payment $payment): void
    {
        $this->transactions->run(fn() => $this->payments->save($payment));
    }

    /**
     * Whether a payment of the order waits for the shop to look at it: its money may have been taken, so the order
     * is not paid again meanwhile.
     */
    public function isHeld(int $orderId): bool
    {
        return array_any($this->payments->ofOrder($orderId), static fn(Payment $payment): bool => $payment->isHeld());
    }

    /** Whether a redirect goes over https to a host: nothing a browser reads another way (`javascript:`, `//`, `\\`). */
    public static function isHttps(string $url): bool
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1 || preg_match('#^https://[^/?\#@:]#i', $url) !== 1) {
            return false;
        }
        $host = parse_url($url, \PHP_URL_HOST);

        return \is_string($host) && $host !== '';
    }
}
