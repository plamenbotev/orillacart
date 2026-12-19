<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Domain;

use OrillaCart\Shared\Domain\Conflict;

/** A new file was asked for at a path the extension has: the file there is kept as it is (PLAN 1107). */
final class PackageFileExists extends Conflict
{
    public function __construct(public readonly string $path)
    {
        parent::__construct('The extension has a file %s already. Open it to change it, or give the new file another name.', 'orillacart_extension_file_exists', values: [$path]);
    }

    public function details(): array
    {
        return ['path' => $this->path];
    }
}
