<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Dto;

/** An add-on's record as the store holds it. */
final readonly class StoredRecord
{
    /** @param array<string, mixed> $data by field, as kept */
    public function __construct(
        public int $id,
        public string $type,
        public int $version,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
        public array $data,
    ) {}

    /**
     * Its data with id, type and the moments, as a script reads it and a person's export lists it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data + ['id' => $this->id, 'type' => $this->type, 'created_at' => $this->createdAt->format(\DATE_ATOM), 'updated_at' => $this->updatedAt->format(\DATE_ATOM)];
    }
}
