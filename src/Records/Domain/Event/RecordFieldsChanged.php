<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * Fields an add-on shares changed on a product, an order or a customer. Announced as the action
 * orillacart_record_fields_changed with their names, never what they say.
 */
final readonly class RecordFieldsChanged implements PublicEvent
{
    /**
     * @param string       $kind   product, order or customer
     * @param string       $addOn  the id of the add-on that keeps them
     * @param list<string> $fields
     */
    public function __construct(public string $kind, public int $id, public string $addOn, public array $fields) {}

    public function hookName(): string
    {
        return 'record_fields_changed';
    }

    public function hookArguments(): array
    {
        return [$this->kind, $this->id, $this->addOn, $this->fields];
    }
}
