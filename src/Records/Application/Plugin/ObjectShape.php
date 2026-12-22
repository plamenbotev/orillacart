<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Records\Domain\RecordRefused;

/**
 * What a plugin gives and takes its objects of one kind as: a class of its own (PluginObjectClass), or values by field
 * (PlainObjects).
 *
 * @template-covariant T of object|array<string, mixed>
 */
interface ObjectShape
{
    /**
     * @param array<string, mixed> $values by field, without one added since the object was kept
     *
     * @return T
     */
    public function make(array $values): object|array;

    /**
     * The values of what the plugin gave.
     *
     * @return array<mixed> by field
     *
     * @throws RecordRefused for what is not of this shape
     */
    public function values(mixed $data): array;

    /**
     * Refuses a value the object could not be given back with: kept so, it could not be read again.
     *
     * @throws RecordRefused
     */
    public function check(string $field, mixed $value): void;
}
