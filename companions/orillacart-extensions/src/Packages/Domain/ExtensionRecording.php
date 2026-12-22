<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * A recording of one run of an extension for its debugger (design 71): what ran, how it ended, the files it ran
 * and its steps. Kept a day at most (Recordings::KEPT_HOURS): it holds what the run saw.
 */
final class ExtensionRecording
{
    public const string TEST = 'test';
    public const string CONSOLE = 'console';
    public const string LIVE = 'live';

    /**
     * @param array<string, mixed> $data the recording: its sources, steps and the stack where it failed
     */
    public function __construct(
        private string $extension,
        private string $source,
        private string $what,
        private string $outcome,
        private ?string $message,
        private array $data,
        private \DateTimeImmutable $recordedAt,
        private int $id = 0,
    ) {}

    /** 0 until it is saved. */
    public function id(): int
    {
        return $this->id;
    }

    public function saved(int $id): void
    {
        $this->id = $id;
    }

    public function extension(): string
    {
        return $this->extension;
    }

    /** test, console or live: what made it */
    public function source(): string
    {
        return $this->source;
    }

    public function what(): string
    {
        return $this->what;
    }

    public function outcome(): string
    {
        return $this->outcome;
    }

    public function message(): ?string
    {
        return $this->message;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    public function recordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}
