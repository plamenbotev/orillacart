<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

/** An add-on's own class for what it keeps, with everything such a class may have. */
final class Appointment
{
    /** @param list<string> $extras */
    public function __construct(
        public readonly \DateTimeImmutable $startsAt,
        public readonly ?int $order = null,
        public readonly int $seats = 1,
        public string $state = 'new',
        public array $extras = [],
        public readonly ?int $customer = null,
    ) {}

    /** Set after it is made; one kept before the field was there has the default. */
    public string $note = '';

    public string $asText {
        get => $this->state . ' ' . $this->startsAt->format('Y-m-d H:i');
    }
}
