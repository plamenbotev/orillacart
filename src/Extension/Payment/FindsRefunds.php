<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Payment;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;

/**
 * A gateway that can find a refund at its provider by the shop's id for it (RefundRequest::$id), for a refund whose
 * answer never came. A provider keeps an idempotency key for a while only (Stripe a day), so the shop looks before
 * it sends such a refund again after 20 hours, and every hour for refunds still waiting: a refund the provider
 * made is recorded, never made twice. A gateway without it cannot have a refund that waited that long sent again;
 * the shop checks at the provider and gives it up. Since version 36.
 */
interface FindsRefunds extends RefundsPayments
{
    /**
     * @param RefundRequest $request the refund as the shop sent it, with the same id
     *
     * @return RefundResult|null done() or pending() for the refund the provider made under that id; null when it
     *                           made none, so it may be sent
     *
     * @throws RefundRefused       when the provider made it and gave up on it
     * @throws ProviderUnavailable
     */
    public function findRefund(RefundRequest $request, Settings $settings): ?RefundResult;
}
