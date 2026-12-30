<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Ordering\Application\Dto\OrderQuery;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Clock\ClockInterface;

/** Each email with something to be about, for a preview or a test: a real order, or a person and a cart made up. */
final readonly class EmailSamples
{
    public function __construct(
        private OrderEmails $orderEmails,
        private LowStockAlerts $lowStock,
        private CartReminders $cartReminders,
        private OrderService $orders,
        private EmailWriter $writer,
        private Site $site,
        private ClockInterface $clock,
        private Authorization $authorization,
        private EditableEmails $editable,
    ) {}

    /**
     * @param int|null $orderId the order an order's email is about; null for the latest
     *
     * @throws EmailRuleViolation for an order's email when the shop has no order to show it with
     * @throws EmailNotWritten
     */
    public function write(EmailMessage $message, ?int $orderId): Email
    {
        $name = $message->name;
        $to = $this->writer->shopAddress();
        if ($message->addOn !== null) {
            return $this->writer->write($message, $to, null, fn(): array => $this->editable->sample($name));
        }
        $url = $this->site->url();
        $now = $this->clock->now();
        $exemption = ['certificate' => 'TX-RESALE-12345', 'regions' => ['US-TX'], 'expires_on' => $now->modify('+30 days')->format('Y-m-d'), 'status' => 'approved', 'refusal' => 'The copy cannot be read.', 'reason' => 'resale'];

        return match ($name) {
            'low-stock' => $this->lowStock->preview(),
            'cart-reminder' => $this->cartReminders->preview($to),
            'account-confirm', 'account-invited' => $this->writer->write($name, $to, null, ['first_name' => 'Ada', 'link' => $url, 'until' => $now->modify('+1 day')->format(\DATE_ATOM), 'guest_orders' => true]),
            'account-exists' => $this->writer->write($name, $to, null, ['login_url' => $url, 'lost_password_url' => $url]),
            'account-welcome' => $this->writer->write($name, $to, null, ['first_name' => 'Ada', 'account_url' => $url, 'lost_password_url' => $url]),
            'email-confirmation' => $this->writer->write($name, $to, null, ['link' => $url, 'hours' => 24]),
            'newsletter-confirm' => $this->writer->write($name, $to, null, ['link' => $url]),
            'withdrawal-link' => $this->writer->write($name, $to, null, ['number' => 1001, 'link' => $url, 'name' => 'Ada Lovelace', 'described' => 'The desk lamp', 'items' => [], 'declared_at' => $now->format(\DATE_ATOM), 'confirmation_email' => $to]),
            'withdrawal-to-confirm' => $this->writer->write($name, $to, null, ['number' => 1001, 'link' => $url, 'name' => 'Ada Lovelace', 'items' => [['name' => 'Desk lamp', 'quantity' => 1]], 'declared_at' => $now->format(\DATE_ATOM), 'confirmation_email' => $to]),
            'withdrawal-not-found' => $this->writer->write($name, $to, null, ['number' => 1001, 'asked_at' => $now->format(\DATE_ATOM)]),
            'withdrawal-unmatched' => $this->writer->write($name, $to, null, ['number' => 1001, 'name' => 'Ada Lovelace', 'described' => null, 'items' => [], 'declared_at' => $now->format(\DATE_ATOM), 'confirmation_email' => $to]),
            'withdrawal-received' => $this->writer->write($name, $to, null, ['number' => 1001, 'name' => 'Ada Lovelace', 'items' => [['name' => 'Desk lamp', 'quantity' => 1]], 'declared_at' => $now->format(\DATE_ATOM), 'confirmation_email' => $to]),
            'gift-card' => $this->writer->write($name, $to, null, ['card' => ['code' => 'ABCD-EFGH-JKLM-NPQR', 'amount' => '50', 'currency' => 'EUR', 'expires_at' => $now->modify('+1 year')->format('Y-m-d'), 'recipient_name' => 'Ada', 'message' => 'Happy birthday!']]),
            'back-in-stock' => $this->writer->write($name, $to, null, ['product' => ['name' => 'Desk lamp', 'variation' => 'Green', 'url' => $url]]),
            'exemption-received', 'exemption-approved', 'exemption-refused', 'exemption-expiring' => $this->writer->write($name, $to, null, ['customer' => ['name' => 'Ada Lovelace', 'email' => $to], 'first_name' => 'Ada', 'account_url' => $url, 'exemption' => $exemption]),
            default => $this->aboutOrder($name, EmailKind::from($message->kind), $orderId),
        };
    }

    /**
     * @throws EmailRuleViolation
     * @throws EmailNotWritten
     */
    private function aboutOrder(string $name, EmailKind $kind, ?int $orderId): Email
    {
        // An order's email shows a real order, the customer's address and what they bought: the editor's right
        // (Settings) is not the orders' right, so a preview or a test of one is for those who may look at orders.
        if (!$this->authorization->isGranted(Capability::VIEW_ORDERS)) {
            throw new EmailRuleViolation('Order emails show a real order, and your role in the shop does not include looking at orders. Ask a shop manager to preview or test this one.', 'orillacart_order_email_right');
        }
        $orderId ??= $this->orders->orders(new OrderQuery(perPage: 1), forShop: true)->orders[0]->number ?? null;
        if ($orderId === null) {
            throw new EmailRuleViolation('Order emails show with an order: the shop has none yet.', 'orillacart_no_order_to_preview');
        }
        try {
            return $this->orderEmails->preview($orderId, $kind, $name === 'order-refunded-in-part');
        } catch (OrderNotFound $e) {
            throw new EmailRuleViolation($e->text, 'orillacart_no_order_to_preview', $e);
        }
    }
}
