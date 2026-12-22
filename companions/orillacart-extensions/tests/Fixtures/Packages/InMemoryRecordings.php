<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Extension\Privacy\HeldEmail;
use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;

/** Held to RecordingsContract with the database's. */
final class InMemoryRecordings implements Recordings
{
    /** @var array<int, ExtensionRecording> by id, oldest first */
    private array $recordings = [];
    private int $last = 0;

    public function save(ExtensionRecording $recording): void
    {
        $recording->saved(++$this->last);
        $this->recordings[$recording->id()] = $recording;
        $this->forgetBefore($recording->recordedAt()->sub(new \DateInterval('PT' . self::KEPT_HOURS . 'H')));
        $kept = array_map(static fn(ExtensionRecording $one): int => $one->id(), $this->recent($recording->extension()));
        $this->forget(static fn(ExtensionRecording $one): bool => $one->extension() === $recording->extension() && !\in_array($one->id(), $kept, true));
    }

    public function recent(string $extension): array
    {
        return \array_slice(array_reverse(array_values(array_filter($this->recordings, static fn(ExtensionRecording $one): bool => $one->extension() === $extension))), 0, self::KEPT);
    }

    public function find(string $extension, int $id): ?ExtensionRecording
    {
        $recording = $this->recordings[$id] ?? null;

        return $recording?->extension() === $extension ? $recording : null;
    }

    public function delete(ExtensionRecording $recording): void
    {
        unset($this->recordings[$recording->id()]);
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->forget(static fn(ExtensionRecording $one): bool => $one->recordedAt() < $before);
    }

    public function forgetMentioning(string $text): void
    {
        $this->forget(static fn(ExtensionRecording $one): bool => HeldEmail::in($one->what() . "\n" . $one->message() . "\n" . json_encode($one->data()), $text));
    }

    public function forgetExtension(string $extension): void
    {
        $this->forget(static fn(ExtensionRecording $one): bool => $one->extension() === $extension);
    }

    /** @param \Closure(ExtensionRecording): bool $which */
    private function forget(\Closure $which): void
    {
        $this->recordings = array_filter($this->recordings, static fn(ExtensionRecording $one): bool => !$which($one));
    }
}
