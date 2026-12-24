<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** The sizes a text comes in. */
enum TextSize: string
{
    case Small = 'small';
    case Normal = 'normal';
    case Large = 'large';
    case Huge = 'huge';

    public function pixels(): int
    {
        return match ($this) {
            self::Small => 13,
            self::Normal => 15,
            self::Large => 18,
            self::Huge => 26,
        };
    }
}
