<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Which page of an add-on's things. */
final readonly class HeldThingsQuery
{
    /** @param int $after the id the page starts after: 0 for the first page, then the answer's "next" */
    public function __construct(#[Assert\PositiveOrZero] public int $after = 0) {}
}
