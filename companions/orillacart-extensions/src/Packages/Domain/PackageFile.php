<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/** One file of an extension: a script (`.ocs`), a template (`templates/….html`), a note, an asset or a pattern. */
final readonly class PackageFile
{
    public const int MAX_PATH_LENGTH = 200;
    public const int MAX_CONTENT_LENGTH = 512 * 1024;

    public function __construct(
        public string $path,
        private string $content,
        private \DateTimeImmutable $updatedAt,
    ) {}

    public function path(): string
    {
        return $this->path;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** A script: compiled with the others. A template is read by its path. */
    public function isScript(): bool
    {
        return str_ends_with($this->path, '.ocs');
    }
}
