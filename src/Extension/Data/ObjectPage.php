<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * A page of an add-on's objects. Since version 42.
 *
 * @template-covariant T of object|array<string, mixed>
 */
final readonly class ObjectPage
{
    /**
     * @param list<KeptObject<T>> $objects
     * @param string|null         $next    where the next page starts (ObjectQuery::$after); null after the last
     */
    public function __construct(
        public array $objects,
        public ?string $next,
    ) {}
}
