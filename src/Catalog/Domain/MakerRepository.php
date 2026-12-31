<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

interface MakerRepository
{
    /** @return list<Maker> by name */
    public function all(): array;

    public function find(int $id): ?Maker;

    public function save(Maker $maker): void;

    public function delete(Maker $maker): void;
}
