<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Data\KeptObject;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;

/** The plugin's addresses, under /wp-json/orillacart/v1/addons. A request is not checked: each method checks what it reads. */
final readonly class Routes
{
    private const array PAID = ['processing', 'shipped', 'completed'];

    public function __construct(
        private Appointments $appointments,
        private Orders $orders,
    ) {}

    /** @return list<string> */
    #[Route('GET', '/acme-bookings/times/{day}', Access::Anyone, patterns: ['day' => '\d{4}-\d{2}-\d{2}'])]
    public function times(Request $request): array
    {
        return array_map(static fn(\DateTimeImmutable $time): string => $time->format(\DATE_ATOM), $this->appointments->free($request->params['day']));
    }

    /** A customer books with an order of theirs; staff with the right, with any. */
    #[Route('POST', '/acme-bookings/appointments', Access::Customer)]
    public function book(Request $request): Answer
    {
        $number = $request->body['order'] ?? null;
        $time = $request->body['starts_at'] ?? null;
        $note = $request->body['note'] ?? '';
        $startsAt = \is_string($time) ? \DateTimeImmutable::createFromFormat(\DATE_ATOM, $time) : false;
        if (!\is_int($number) || $startsAt === false || !\is_string($note) || mb_strlen($note) > 500) {
            throw new Refused(__('Say the order\'s number, the time and, if you like, a note of up to 500 characters.', 'acme-bookings'));
        }
        $order = $this->orders->find($number);
        if ($order === null || ($order->customerId !== $request->userId && !current_user_can('orillacart_addon_' . Plugin::RIGHT))) {
            throw new Refused(__('There is no such order.', 'acme-bookings'), 404);
        }
        if (!\in_array($order->status, self::PAID, true)) {
            throw new Refused(__('An appointment is booked once the order is paid.', 'acme-bookings'), 409);
        }
        $kept = $this->appointments->book($number, $startsAt, $note) ?? throw new Refused(__('That time is not free. Choose another.', 'acme-bookings'), 409);

        return Answer::json(self::shown($kept), 201);
    }

    /** @return array{appointments: list<array<string, mixed>>, next: string|null} */
    #[Route('GET', '/acme-bookings/appointments', Plugin::RIGHT, keys: true)]
    #[Tool('acme_bookings_coming', 'List appointments', 'The appointments to come, the next first. A page ends with "next": give it as "after" for the page that follows.', [
        'type' => 'object',
        'properties' => ['after' => ['type' => 'string']],
        'additionalProperties' => false,
    ])]
    public function coming(Request $request): array
    {
        $after = $request->query['after'] ?? null;
        try {
            $page = $this->appointments->coming(\is_string($after) ? $after : null);
        } catch (\InvalidArgumentException) {
            throw new Refused(__('There is no such page.', 'acme-bookings'));
        }

        return ['appointments' => array_map(self::shown(...), $page->objects), 'next' => $page->next];
    }

    #[Route('DELETE', '/acme-bookings/appointments/{id}', Plugin::RIGHT, patterns: ['id' => '\d+'], keys: true)]
    #[Tool('acme_bookings_cancel', 'Cancel an appointment', 'Cancels an appointment and frees its time. The customer is not told.', [
        'type' => 'object',
        'properties' => ['id' => ['type' => 'integer']],
        'required' => ['id'],
        'additionalProperties' => false,
    ])]
    public function cancel(Request $request): void
    {
        $this->appointments->cancel((int) $request->params['id']) || throw new Refused(__('There is no such appointment.', 'acme-bookings'), 404);
    }

    /**
     * @param KeptObject<Appointment> $kept
     *
     * @return array<string, mixed>
     */
    private static function shown(KeptObject $kept): array
    {
        return [
            'id' => $kept->id,
            'order' => $kept->data->order,
            'starts_at' => $kept->data->startsAt->setTimezone(wp_timezone())->format(\DATE_ATOM),
            'note' => $kept->data->note,
        ];
    }
}
