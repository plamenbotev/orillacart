<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** One of an add-on's things that has words to translate. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class HeldThing
{
    public function __construct(public int $id, public string $title) {}
}
