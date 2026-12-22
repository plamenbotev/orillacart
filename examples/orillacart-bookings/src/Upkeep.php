<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Event\ShopEvent;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Shop;

/** What happens without anyone asking: the reminder, the shop's events, and forgetting what is old. */
final readonly class Upkeep
{
    public const string REMIND = 'acme_bookings_remind';

    public function __construct(
        private Appointments $appointments,
        private Slots $slots,
        private Orders $orders,
        private Emails $emails,
        private Shop $shop,
    ) {}

    #[Job(self::REMIND, shows: ['appointment'])]
    public function remind(int $appointment): void
    {
        $kept = $this->appointments->find($appointment);
        $order = $kept === null ? null : $this->orders->find($kept->data->order);
        // Cancelled meanwhile, or an order placed to try the shop out: nobody waits for this mail.
        if ($kept === null || $order === null || $order->test) {
            return;
        }
        $when = wp_date(__('F j, Y, H:i', 'acme-bookings'), $kept->data->startsAt->getTimestamp());
        /* translators: %s: day and time */
        $text = \sprintf(__('We look forward to seeing you on %s.', 'acme-bookings'), (string) $when);
        if (!$this->emails->send($order->email, __('Your appointment', 'acme-bookings'), '<p>' . esc_html($text) . '</p>')) {
            throw new \RuntimeException('The mail system did not take the reminder.'); // tried again
        }
    }

    /** In the background, so it is tried again until it is done. */
    #[OnEvent(ShopEvent::OrderStatusChanged, background: true)]
    public function follow(int $order, string $status): void
    {
        if (\in_array($status, ['cancelled', 'failed', 'refunded'], true)) {
            $this->appointments->cancelOrder($order);
        }
    }

    /** The store dropped the appointments with the order; the slots are the plugin's to free. */
    #[OnEvent(ShopEvent::OrderDeleted, background: true)]
    public function free(int $order): void
    {
        $this->slots->freeOrder($order);
    }

    /** As long as the owner keeps the shop's own history. */
    #[Every(Interval::Daily)]
    public function tidy(): void
    {
        $this->appointments->forgetBefore(current_datetime()->modify(\sprintf('-%d days', $this->shop->historyDays())));
    }
}
