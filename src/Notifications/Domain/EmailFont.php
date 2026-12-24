<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

/** The fonts mail programs have: an email cannot bring its own. */
enum EmailFont: string
{
    case System = 'system';
    case Arial = 'arial';
    case Verdana = 'verdana';
    case Trebuchet = 'trebuchet';
    case Georgia = 'georgia';
    case Times = 'times';

    public function css(): string
    {
        return match ($this) {
            self::System => "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif",
            self::Arial => 'Arial,Helvetica,sans-serif',
            self::Verdana => 'Verdana,Geneva,sans-serif',
            self::Trebuchet => "'Trebuchet MS',Tahoma,sans-serif",
            self::Georgia => "Georgia,'Times New Roman',serif",
            self::Times => "'Times New Roman',Times,serif",
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
