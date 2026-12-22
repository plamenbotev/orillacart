<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCartExtensions\Scripting\Application\ViewSources;

/** One extension's templates in unit tests, by path, and its words as the test gives them. */
final readonly class TemplatesInMemory implements ViewSources
{
    /**
     * @param array<string, string> $templates path → source
     * @param array<string, string> $words     words → the extension's translation
     */
    public function __construct(private string $extension, private array $templates = [], private array $words = []) {}

    public function source(string $extension, string $path): ?string
    {
        return $extension === $this->extension ? ($this->templates[$path] ?? null) : null;
    }

    public function word(string $extension, string $words): string
    {
        return $extension === $this->extension ? ($this->words[$words] ?? $words) : $words;
    }
}
