<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

/** Says what people call the add-ons that keep records, for a person's export. Tagged by the kernel. */
interface NamesOwners
{
    public const string OWNERS_TAG = 'orillacart.names_record_owners';

    /** @return array<string, string> names by RecordOwner::key() */
    public function names(): array;
}
