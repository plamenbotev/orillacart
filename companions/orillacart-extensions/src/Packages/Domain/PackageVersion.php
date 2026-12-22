<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * The files of an extension as they stood after one save: kept on every write, delete, import and restore, so a
 * manager can read what changed and go back to any of them.
 */
final readonly class PackageVersion
{
    public const int KEPT = 30;
    public const int MAX_NOTE_LENGTH = 120;

    /**
     * @param array<string, string> $files path → content
     */
    public function __construct(
        private int $number,
        private string $note,
        private array $files,
        private string $checksum,
        private \DateTimeImmutable $createdAt,
    ) {}

    public function number(): int
    {
        return $this->number;
    }

    public function note(): string
    {
        return $this->note;
    }

    /** @return array<string, string> path → content */
    public function files(): array
    {
        return $this->files;
    }

    public function checksum(): string
    {
        return $this->checksum;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
