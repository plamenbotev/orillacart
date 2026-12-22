<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * An object of the add-on's as the store holds it. Since version 42.
 *
 * @template-covariant T of object|array<string, mixed>
 */
final readonly class KeptObject
{
    /**
     * @param int $version counted up by every change: what Objects::update() knows a change since by
     * @param T   $data    an object of the class declared, or the values by field
     */
    public function __construct(
        public int $id,
        public int $version,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
        public object|array $data,
    ) {}
}
