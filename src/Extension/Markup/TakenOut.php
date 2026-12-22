<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Markup;

/** What cleaning takes out of HTML or an SVG, for an editor to show (Markup). Since version 42. */
final readonly class TakenOut
{
    /**
     * @param int    $line where it is, from 1
     * @param string $why  what it is and why it goes, in the language of whoever asks; plain text, to be escaped
     * @param bool   $runs whether it would have run a script
     */
    public function __construct(
        public int $line,
        public string $why,
        public bool $runs = false,
    ) {}
}
