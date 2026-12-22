<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\RefundRefused;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\Payment\RefundResult;
use OrillaCart\Extension\Payment\RefundsPayments;
use OrillaCart\Extension\Settings;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/** A scripted gateway with a `refund(request, settings)` function: the shop offers refunds through it. */
final class ScriptedRefundingGateway extends ScriptedPaymentGateway implements RefundsPayments
{
    public function refund(RefundRequest $request, Settings $settings): RefundResult
    {
        try {
            $answer = $this->call('refund', [Values::refund($request), self::values($settings)]);
            // What a notification says of a refund made (payment.refunded): the money went back all the same, and
            // taken for no answer it would be asked for again.
            $result = $answer instanceof PaymentOutcome && $answer->status === PaymentOutcome::REFUNDED && $answer->refundId !== null && $answer->refundId !== ''
                ? RefundResult::done($answer->refundId)
                : $this->expect($answer, RefundResult::class, 'refund');
        } catch (HandlerFailed $e) {
            throw new RefundRefused($e->getMessage(), 0, $e);
        }
        \assert($result instanceof RefundResult);

        return $result;
    }
}
