<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Domain\RecordRefused;

/**
 * Says which fields add-ons of its kind declared on the shop's products, orders and customers, and what one may hold: the
 * script extensions' and the PHP plugins' each. Tagged by the kernel.
 */
interface DeclaresFields
{
    public const string FIELDS_TAG = 'orillacart.declares_fields';

    /**
     * @param string $kind product, order or customer
     *
     * @return list<FieldSection> one per add-on that declares any on the kind
     */
    public function sections(string $kind): array;

    /**
     * A value sent by the record's screen, as the store keeps it.
     *
     * @param FieldSection $section one of sections(), with the field
     *
     * @throws RecordRefused for a value the field does not take
     */
    public function checked(FieldSection $section, FieldSpec $field, mixed $value): mixed;
}
