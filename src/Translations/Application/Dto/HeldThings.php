<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** A page of an add-on's things that have words. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class HeldThings
{
    public function __construct(
        /** @var list<HeldThing> */
        public array $things,
        /** What to ask for the next page after; null on the last. */
        public ?int $next,
    ) {}
}
