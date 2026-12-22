<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/** How often the shop runs an add-on's scheduled work (Every). Since version 40. */
enum Interval: string
{
    case Hourly = 'hourly';
    case TwiceDaily = 'twicedaily';
    case Daily = 'daily';
    case Weekly = 'weekly';

    public function seconds(): int
    {
        return match ($this) {
            self::Hourly => 3600,
            self::TwiceDaily => 43_200,
            self::Daily => 86_400,
            self::Weekly => 604_800,
        };
    }
}
