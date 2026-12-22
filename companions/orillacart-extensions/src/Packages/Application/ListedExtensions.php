<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;

/** The installed extensions as the list has them, read from their rows only where the list is not known. */
interface ListedExtensions
{
    /** @return list<ListedExtension> by id */
    public function listed(): array;
}
