<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

use OrillaCart\Shared\Domain\NotFound;

final class MakerNotFound extends NotFound
{
    public function __construct(int $id)
    {
        parent::__construct('Maker %d does not exist.', 'orillacart_maker_not_found', values: [$id]);
    }
}
