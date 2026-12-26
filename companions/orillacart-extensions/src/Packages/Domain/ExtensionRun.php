<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/** One run of an extension's handler or console function: what ran, how it ended and what it used. */
final readonly class ExtensionRun
{
    public const string OK = 'ok';
    public const string REFUSED = 'refused';
    public const string UNAVAILABLE = 'unavailable';
    public const string ERROR = 'error';
    public const string STOPPED = 'stopped';
    /** What a visitor's browser said went wrong in a script of the extension's: no run, but told with them. */
    public const string BROWSER = 'browser';
    public const int MAX_WHAT_LENGTH = 120;

    /**
     * @param array<string, mixed> $used
     */
    public function __construct(
        private string $what,
        private string $outcome,
        private ?string $message,
        private array $used,
        private \DateTimeImmutable $ranAt,
    ) {}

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
    public function used(): array
    {
        return $this->used;
    }

    public function ranAt(): \DateTimeImmutable
    {
        return $this->ranAt;
    }
}
