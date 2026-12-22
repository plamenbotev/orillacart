<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Background\Every;
use OrillaCart\Extension\Background\Interval;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Event\ShopEvent;

/** An add-on's class with work in the background: an event's, a job of its own and a schedule. */
final class WorkingAddOn
{
    /** @var list<string> */
    public array $done = [];
    /** How many times the job fails before it works. */
    public int $failures = 0;

    #[OnEvent(ShopEvent::OrderNoteAdded, background: true)]
    public function noted(int $order, string $note): void
    {
        $this->done[] = "note {$order} {$note}";
    }

    #[Job('acme_remind')]
    public function remind(int $booking, ?string $how = null): void
    {
        if ($this->failures-- > 0) {
            throw new \RuntimeException('The calendar did not answer.');
        }
        $this->done[] = "remind {$booking} {$how}";
    }

    #[Every(Interval::Daily)]
    public function tidy(): void
    {
        $this->done[] = 'tidy';
    }
}
