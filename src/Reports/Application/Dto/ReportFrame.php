<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Application\Dto;

/**
 * The days a report covers and compares, its currency, which day counts for sales and how current it is.
 */
final readonly class ReportFrame
{
    /**
     * @param list<string> $otherCurrencies currencies of paid orders the report leaves out: it counts the shop's own
     * @param int          $pending         orders changed but not counted yet: the report catches up soon
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $interval,
        public ?string $previousFrom,
        public ?string $previousTo,
        public string $currency,
        public string $reportDay,
        public array $otherCurrencies,
        public int $pending,
    ) {}
}
