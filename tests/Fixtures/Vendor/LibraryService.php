<?php

declare(strict_types=1);

namespace OrillaCart\Vendor\Example;

/** A library's class as the release names it, moved under OrillaCart\Vendor\ (PluginClassesTest; composer.json's autoload-dev maps it). */
final readonly class LibraryService
{
    public function __construct(public string $name) {}
}
