<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/** Where an extension's templates and their words come from (design 83): the package's running files. */
interface ViewSources
{
    /** The source of the extension's template at that path in its templates folder, or null when it has none. */
    public function source(string $extension, string $path): ?string;

    /** The words in the language shown, as the extension's translations have them. */
    public function word(string $extension, string $words): string;
}
