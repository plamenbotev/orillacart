<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * Says what the parts of an add-on keep, where they are only known at run time (StoreDeclaration::$parts). Asked when
 * the shop shows a record or answers about a person, so what it reads is read then, not when the add-on registers.
 * Since version 42.
 */
interface StoreParts
{
    /**
     * The parts that are on now: their fields are shown, edited, printed and filtered by, as each field says.
     *
     * @return list<StorePart>
     */
    public function parts(): array;

    /**
     * What people know each part by, those that are off too, since what they kept is in a person's export all the same.
     *
     * @return array<string, string> titles by the part's name
     */
    public function titles(): array;
}
