<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Payment\RefundResult;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `payment`: what a scripted payment gateway answers with, the add-on API's own outcomes. A script passes them
 * back as it got them; it cannot look inside. A redirect, and a form posted, goes over https to a host the extension declared.
 */
final readonly class PaymentFunctions implements HostNamespace
{
    public function functions(): array
    {
        return [
            new HostFunction('payment.redirect', static fn(Context $c, mixed $url, mixed $reference): PaymentStart => PaymentStart::redirect(self::provider($c, 'payment.redirect', Values::text($url)), Values::text($reference)), 2, 2, 'payment.redirect(url, reference): send the customer to the provider, over https to a host declared under needs.http; the reference names the payment from then on', writes: false),
            new HostFunction('payment.post', self::post(...), 3, 3, 'payment.post(url, { field: value, … }, reference): send the customer to a provider that wants a form posted from their browser, over https to a host declared under needs.http; the fields go in the order written, as text; the reference names the payment from then on', writes: false),
            new HostFunction('payment.offline', static fn(Context $c): PaymentStart => PaymentStart::offline(), 0, 0, 'payment.offline(): the order is placed and paid outside the shop (a transfer)', writes: false),
            new HostFunction('payment.completed', static fn(Context $c, mixed $reference, mixed $transactionId, mixed $amount = null, mixed $currency = null): PaymentOutcome => PaymentOutcome::completed(Values::text($reference), Values::text($transactionId), Values::amount($amount), Ops::currencyFor($amount, $currency)), 2, 4, 'payment.completed(reference, transaction_id, amount?, currency?): the payment is made', writes: false),
            new HostFunction('payment.held', static fn(Context $c, mixed $reference, mixed $transactionId = null): PaymentOutcome => PaymentOutcome::held(Values::text($reference), Values::optionalText($transactionId)), 1, 2, 'payment.held(reference, transaction_id?): the provider holds it for review', writes: false),
            new HostFunction('payment.failed', static fn(Context $c, mixed $reference, mixed $transactionId = null): PaymentOutcome => PaymentOutcome::failed(Values::text($reference), Values::optionalText($transactionId)), 1, 2, 'payment.failed(reference, transaction_id?): the payment failed', writes: false),
            new HostFunction('payment.cancelled', static fn(Context $c, mixed $reference): PaymentOutcome => PaymentOutcome::cancelled(Values::text($reference)), 1, 1, 'payment.cancelled(reference): the customer gave up', writes: false),
            new HostFunction('payment.pending', static fn(Context $c, mixed $reference): PaymentOutcome => PaymentOutcome::pending(Values::text($reference)), 1, 1, 'payment.pending(reference): nothing is known yet; the shop asks again later', writes: false),
            new HostFunction('payment.disputed', static fn(Context $c, mixed $reference, mixed $reason, mixed $transactionId = null): PaymentOutcome => PaymentOutcome::disputed(Values::text($reference), Values::text($reason), Values::optionalText($transactionId)), 2, 3, 'payment.disputed(reference, reason, transaction_id?): the customer disputes it with the provider', writes: false),
            new HostFunction('payment.refunded', static fn(Context $c, mixed $reference, mixed $refundId, mixed $amount, mixed $currency = null, mixed $transactionId = null, mixed $request = null): PaymentOutcome => PaymentOutcome::refunded(Values::text($reference), Values::text($refundId), Values::amount($amount) ?? '0', Ops::currencyFor($amount, $currency), Values::optionalText($transactionId), Values::optionalText($request)), 3, 6, 'payment.refunded(reference, refund_id, amount, currency?, transaction_id?, request?): the provider refunded this much', writes: false),
            new HostFunction('payment.refund_done', static fn(Context $c, mixed $reference): RefundResult => RefundResult::done(Values::text($reference)), 1, 1, 'payment.refund_done(reference): the refund is made', writes: false),
            new HostFunction('payment.refund_pending', static fn(Context $c, mixed $reference): RefundResult => RefundResult::pending(Values::text($reference)), 1, 1, 'payment.refund_pending(reference): the provider will refund; the shop checks later', writes: false),
        ];
    }

    private static function post(Context $c, mixed $url, mixed $fields, mixed $reference): PaymentStart
    {
        $url = self::provider($c, 'payment.post', Values::text($url));
        if (!\is_array($fields)) {
            throw new ScriptError('payment.post sends a map of fields: { amount: "10.00" }');
        }
        try {
            return PaymentStart::post($url, array_map(Ops::text(...), $fields), Values::text($reference));
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    /** The provider's page: over https, on a host the extension declared under needs.http. */
    private static function provider(Context $c, string $function, string $url): string
    {
        $host = parse_url($url, \PHP_URL_HOST);
        if (Grant::leadsTo($url, $c->grant->hosts)) {
            return $url;
        }
        throw new ScriptError(\sprintf('%s goes over https to a host declared in needs.http, not %s', $function, \is_string($host) && $host !== '' ? $host : $url));
    }
}
