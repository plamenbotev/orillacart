<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/** A field an add-on or a script extension keeps on the shop's records and lets other add-ons read (RecordField::$shared). Since version 71. */
final readonly class SharedField
{
    /**
     * @param string       $key        "<add-on>.<field>", as SharedFields takes and answers it
     * @param string       $addOn      the id of the add-on or extension that keeps it
     * @param string       $addOnTitle what people call that add-on, in the language of the moment
     * @param string       $title      what people call the field, in the language of the moment
     * @param list<string> $of         the texts of a Kind::Choice
     * @param mixed        $default    what holds while nothing is set, as Store::fields() would answer it; null for none
     */
    public function __construct(
        public string $key,
        public string $addOn,
        public string $addOnTitle,
        public string $title,
        public Kind $kind,
        public array $of = [],
        public mixed $default = null,
    ) {}
}
