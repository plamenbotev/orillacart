<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartClearing;
use OrillaCart\Cart\Application\CartPlacing;
use OrillaCart\Checkout\Application\Dto\CheckedOrder;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Payment\Application\Dto\StartPayment;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * What follows an order checkout recorded: its notes, its payment started (the order cancelled and the cart given
 * back when it cannot start), the cart emptied once the order is the customer's to pay.
 */
final readonly class OrderPaymentStart
{
    public function __construct(
        private OrderService $orders,
        private OrderPayments $orderPayments,
        private OrderLinks $links,
        private Payments $payments,
        private VatNumbers $vatNumbers,
        private CartPlacing $placing,
        private CartClearing $clearing,
        private Transactions $transactions,
    ) {}

    /**
     * @param list<string>     $notes         the add-ons' failures while it was placed
     * @param bool             $acceptedTerms the shop asked the customer to accept its terms of sale, and they did
     * @param \Closure(): void $ordered       what the order leaves the shopper, once it is theirs
     *
     * @throws PaymentProviderUnavailable when the payment cannot start; the order is then cancelled
     * @throws CheckoutRuleViolation      for a way to pay no longer offered; the order is then cancelled
     */
    public function start(OrderView $order, CheckedOrder $checked, PlaceOrder $command, array $notes, bool $acceptedTerms, \Closure $ordered): PlacedOrderView
    {
        foreach ([...$notes, ...$checked->addressNotes] as $failure) {
            $this->orders->addNote($order->number, new AddOrderNote($failure), null);
        }
        if ($acceptedTerms) {
            $this->orders->note($order->number, 'The customer accepted the terms of sale.');
        }
        $mismatch = $this->vatNumbers->nameMismatch($checked->reverse, trim($command->billing->firstName . ' ' . $command->billing->lastName), $command->email);
        if ($mismatch !== null) {
            $this->orders->needsAttention($order->number, $mismatch);
        }
        $receiptUrl = $this->links->receiptUrl($order->number);
        $contents = $checked->contents;
        $gateway = $checked->gateway;

        if ($gateway === null) {
            $this->clearing->clear($contents->cartId, $order->number, $order->total, $order->currency);
            $ordered();

            return $this->placed($order->number, $receiptUrl, null);
        }
        try {
            $payment = $this->payments->start(StartPayment::forOrder($order, $gateway));
        } catch (PaymentProviderUnavailable|PaymentMethodNotFound $e) {
            // The stock and the coupons' uses go back, and the customer keeps the cart to try again.
            // Together: an order cancelled with its cart still marked as being ordered from would keep the cart
            // from being ordered again until the mark ran out.
            $this->transactions->run(function () use ($order, $contents): void {
                $this->orders->cancel($order->number, 'The payment could not start.');
                $this->placing->notPlacing($contents->cartId);
            });
            if ($e instanceof PaymentMethodNotFound) {
                // Turned off between the summary and the order: the customer chooses another way to pay.
                throw new CheckoutRuleViolation('This way to pay is no longer offered. Choose another.', 'orillacart_payment_required', $e);
            }

            throw $e;
        }
        // Only now is the order the customer's to pay, and the cart done with.
        $this->clearing->clear($contents->cartId, $order->number, $order->total, $order->currency);
        $ordered();
        if ($payment->isOffline()) {
            $this->orderPayments->hold($order->number);
        }

        return $this->placed($order->number, $receiptUrl, $payment->redirectUrl);
    }

    private function placed(int $number, string $receiptUrl, ?string $redirectUrl): PlacedOrderView
    {
        $order = $this->orders->order($number);

        return new PlacedOrderView($order->number, $order->status, $order->total, $receiptUrl, $redirectUrl);
    }
}
