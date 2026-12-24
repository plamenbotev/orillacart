<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** How two columns share the width; three are always as wide as each other. */
enum ColumnWidths: string
{
    case Equal = 'equal';
    case WideFirst = 'wide_first';
    case WideLast = 'wide_last';

    /**
     * Each column's part of the width, in hundredths.
     *
     * @return list<int>
     */
    public function of(int $columns): array
    {
        return match (true) {
            $columns === 2 && $this === self::WideFirst => [67, 33],
            $columns === 2 && $this === self::WideLast => [33, 67],
            $columns === 2 => [50, 50],
            default => array_fill(0, $columns, intdiv(100, $columns)),
        };
    }
}
