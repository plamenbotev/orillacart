<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Infrastructure\Privacy;

use OrillaCart\Jobs\Application\FailedJobs;
use OrillaCart\Jobs\Application\JobHandlers;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Jobs\Application\KeptAtErasure;
use OrillaCart\Jobs\Application\NamesPeople;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * The shop's jobs that were given the email of a person erased are taken back, failed and waiting alike, as one that
 * waits could fail later and be kept with the email: where each type keeps one its handler says (NamesPeople). The
 * waiting ones that carry out the erasure, or a right of the person's, stay (KeptAtErasure). An add-on's are the add-on's to take back (Background\Jobs::forget), as nobody else knows what they
 * were given.
 */
final readonly class ForgetErasedCustomers implements ErasesPersonalData
{
    public function __construct(private FailedJobs $failed, private JobQueue $queue, private JobHandlers $handlers) {}

    /** The jobs are found by an email alone, and an order's may be somebody else's. */
    public function erasedFromOrder(int $orderId, string $email): void {}

    /** A person erased who had no order, as a newsletter sign-up whose sync failed: their jobs go too. */
    public function erasedPerson(string $email): void
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') {
            return;
        }
        foreach ($this->handlers->types() as $type) {
            $handler = $this->handlers->get($type);
            if (!$handler instanceof NamesPeople) {
                continue;
            }
            $this->failed->forgetWhere($type, static fn(array $payload): bool => self::names($handler, $payload, $email));
            if (!$handler instanceof KeptAtErasure) {
                $this->queue->forgetWhere($type, static fn(array $payload): bool => self::names($handler, $payload, $email));
            }
        }
    }

    /** @param array<string, mixed> $payload */
    private static function names(NamesPeople $handler, array $payload, string $email): bool
    {
        return array_any($handler::emailsIn($payload), static fn(mixed $one): bool => \is_string($one) && mb_strtolower(trim($one)) === $email);
    }

    /** A customer's jobs carry their email, which erasedPerson takes. */
    public function erasedCustomer(int $customerId): void {}
}
