<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** Who holds words the owner translates in the shop: a kind of thing of an add-on's. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class WordHolder
{
    public function __construct(public string $name, public string $label) {}
}
