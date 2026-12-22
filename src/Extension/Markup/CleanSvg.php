<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Markup;

/** An SVG as it may be served (Markup::svg()). Since version 42. */
final readonly class CleanSvg
{
    /**
     * @param string|null    $svg      the picture written anew from what was checked: serve this, not the file it was read
     *                                 from. Null when it does more than draw
     * @param list<TakenOut> $takenOut what was left out of it, or why it is refused
     */
    public function __construct(
        public ?string $svg,
        public array $takenOut = [],
    ) {}
}
