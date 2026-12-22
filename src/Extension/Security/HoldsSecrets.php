<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Security;

/**
 * The sealed values an add-on keeps in options or tables of its own (Registry::holdsSecrets()): the shop counts those
 * sealed with an earlier key on its Status screen, and `wp orillacart doctor --fix` seals them again. Since version 42.
 */
interface HoldsSecrets
{
    /** The add-on's id: lowercase letters, digits and underscores, up to 40. */
    public function id(): string;

    /** @return array<array-key, string> every sealed value kept, by keys of the add-on's own */
    public function sealed(): array;

    /**
     * Keeps these in place of the ones of the same keys, in a transaction of the shop's. The others stay.
     *
     * @param array<array-key, string> $sealed
     */
    public function replace(array $sealed): void;
}
