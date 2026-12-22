<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

use OrillaCart\Extension\Translation\HoldsWords;

/** An add-on's holder of words to translate, as it registered it. */
final readonly class HeldWords
{
    public function __construct(
        public HoldsWords $holder,
        /** The add-on has fields for the translations on a screen of its own: the shop's leaves them out. */
        public bool $ownScreen = false,
    ) {}
}
