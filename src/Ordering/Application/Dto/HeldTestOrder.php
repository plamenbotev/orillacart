<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Shared\Domain\Text;

/** A test order the removal left, and why: another area keeps it until the shop settles it (design 62). */
final readonly class HeldTestOrder
{
    public function __construct(
        public int $number,
        public Text $reason,
    ) {}
}
