<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** Where a piece stands across the email; at the start of the line, in the reader's direction, when it says nothing. */
enum Align: string
{
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';
}
