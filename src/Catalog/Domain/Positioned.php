<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/** What the admin screen puts in order by dragging: an attribute, an option of one. */
interface Positioned
{
    public function position(): int;

    public function isSaved(): bool;

    /** Its id; only for one that is saved. */
    public function id(): int;
}
