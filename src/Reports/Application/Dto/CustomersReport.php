<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * Who bought in a period: new and returning customers over time, and those who spent the most. Those are named, so
 * they are shown only to staff who may see the customers; others get the report without them.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class CustomersReport
{
    /**
     * @param list<array{date: string, new: int, returning: int, new_total: string, returning_total: string}> $series
     * @param list<array{customer_id: ?int, name: string, orders: int, total: string}>                        $top
     */
    public function __construct(
        public ReportFrame $frame,
        public SalesTotals $totals,
        public ?SalesTotals $previous,
        public array $series,
        #[Shows(Capability::VIEW_CUSTOMERS)]
        public array $top,
    ) {}

    /** The same report without the customers named. */
    public function withoutNames(): self
    {
        return new self($this->frame, $this->totals, $this->previous, $this->series, []);
    }
}
