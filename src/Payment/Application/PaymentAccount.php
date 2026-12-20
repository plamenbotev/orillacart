<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Extension\Payment\NamesAccounts;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;

/** The provider's account or mode a payment was made in (NamesAccounts), and whether the settings left it. */
final class PaymentAccount
{
    /**
     * @throws PaymentProviderUnavailable when the gateway cannot tell which account its settings point at now: the
     *                                    shop does not guess (PLAN 1125)
     */
    public static function of(PaymentGateway $gateway, Settings $settings): ?string
    {
        if (!$gateway instanceof NamesAccounts) {
            return null;
        }
        try {
            return mb_substr($gateway->account($settings), 0, 100);
        } catch (ProviderUnavailable $e) {
            throw new PaymentProviderUnavailable($e->provider, $e->getMessage(), $e);
        }
    }

    /**
     * Whether the settings point at another account or mode than the payment was made in.
     *
     * @throws PaymentProviderUnavailable when the gateway cannot tell which account its settings point at now
     */
    public static function left(Payment $payment, PaymentGateway $gateway, Settings $settings): bool
    {
        $now = self::of($gateway, $settings);

        return $payment->account() !== null && $now !== null && $now !== $payment->account();
    }
}
