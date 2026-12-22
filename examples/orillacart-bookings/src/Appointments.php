<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Extension\Data\KeptObject;
use OrillaCart\Extension\Data\ObjectPage;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\Objects;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Event\Events;

/** Books and cancels appointments: the one place that keeps an appointment, its slot and its reminder together. */
final readonly class Appointments
{
    private const string REMINDED_BEFORE = '-1 day';

    /** @var Objects<Appointment> */
    private Objects $objects;

    /** @param list<int> $hours */
    public function __construct(
        Store $store,
        private Slots $slots,
        private Transactions $transactions,
        private Events $events,
        private Jobs $jobs,
        private array $hours,
    ) {
        $this->objects = $store->objectsOf(Appointment::class);
    }

    /** @return list<\DateTimeImmutable> the times of a day that can still be booked, in the shop's time */
    public function free(string $day): array
    {
        $midnight = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, wp_timezone());
        if ($midnight === false || $midnight->format('Y-m-d') !== $day) {
            return [];
        }
        $taken = $this->slots->taken($midnight, $midnight->modify('+1 day'));
        $now = current_datetime();

        return array_values(array_filter(
            array_map(static fn(int $hour): \DateTimeImmutable => $midnight->setTime($hour, 0), $this->hours),
            static fn(\DateTimeImmutable $time): bool => $time > $now && !\in_array($time->getTimestamp(), $taken, true),
        ));
    }

    /**
     * @return KeptObject<Appointment>|null null when the time is not one of the free ones, or another took it a moment ago
     */
    public function book(int $order, \DateTimeImmutable $startsAt, string $note = ''): ?KeptObject
    {
        $startsAt = $startsAt->setTimezone(wp_timezone());
        if (!\in_array($startsAt->getTimestamp(), array_map(static fn(\DateTimeImmutable $time): int => $time->getTimestamp(), $this->free($startsAt->format('Y-m-d'))), true)) {
            return null;
        }

        // All of it is kept, or none; what listens to the event, and the job, wait until it is.
        return $this->transactions->run(function () use ($order, $startsAt, $note): ?KeptObject {
            if (!$this->slots->take($startsAt, $order)) {
                return null;
            }
            $kept = $this->objects->create(new Appointment($order, $startsAt, $note));
            $reminder = $startsAt->modify(self::REMINDED_BEFORE);
            if ($reminder > current_datetime()) {
                $this->jobs->push(Upkeep::REMIND, [$kept->id], $reminder, (string) $kept->id);
            }
            $this->events->announce(Plugin::BOOKED, ['appointment' => $kept->id, 'order' => $order]);

            return $kept;
        });
    }

    /** Whether there was one to cancel. */
    public function cancel(int $id): bool
    {
        return $this->transactions->run(function () use ($id): bool {
            $kept = $this->objects->find($id);
            if ($kept === null || !$this->objects->delete($id)) {
                return false;
            }
            $this->slots->free($kept->data->startsAt);
            $this->jobs->cancel(Upkeep::REMIND, (string) $id);
            $this->events->announce(Plugin::CANCELLED, ['appointment' => $id, 'order' => $kept->data->order]);

            return true;
        });
    }

    public function cancelOrder(int $order): void
    {
        foreach ($this->objects->query(new ObjectQuery(['order' => $order], limit: 200))->objects as $kept) {
            $this->cancel($kept->id);
        }
    }

    /** @return KeptObject<Appointment>|null */
    public function find(int $id): ?KeptObject
    {
        return $this->objects->find($id);
    }

    /** @return ObjectPage<Appointment> those to come, the next first */
    public function coming(?string $after = null): ObjectPage
    {
        return $this->objects->query(new ObjectQuery(['startsAt >=' => current_datetime()], 'startsAt', after: $after));
    }

    public function forgetBefore(\DateTimeImmutable $moment): void
    {
        do {
            $old = $this->objects->query(new ObjectQuery(['startsAt <' => $moment]))->objects;
            $this->transactions->run(function () use ($old): void {
                foreach ($old as $kept) {
                    $this->objects->delete($kept->id);
                }
            });
        } while ($old !== []);
        $this->slots->forgetBefore($moment);
    }
}
