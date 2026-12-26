<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * The files of an extension as they stood after one save: kept on every write, delete, import and restore, so a
 * manager can read what changed and go back to any of them. The latest KEPT stay, and besides them the latest one a
 * person saved and the latest one somebody enabled: an assistant writes files without asking, and must not push out what
 * its edits are to be measured against.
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
        private bool $byKey = false,
        private bool $enabled = false,
    ) {}

    /** Whether it was saved by a request with a key, an assistant's among them, and not by a person logged in. */
    public function byKey(): bool
    {
        return $this->byKey;
    }

    /** Whether the extension was enabled with these files. */
    public function enabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Those that go, of all there are.
     *
     * @param list<self> $versions newest first
     *
     * @return list<int> their numbers
     */
    public static function past(array $versions): array
    {
        $stay = [
            array_find($versions, static fn(self $version): bool => !$version->byKey),
            array_find($versions, static fn(self $version): bool => $version->enabled),
        ];

        return array_values(array_map(static fn(self $version): int => $version->number, array_filter(\array_slice($versions, self::KEPT), static fn(self $version): bool => !\in_array($version, $stay, true))));
    }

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
