<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;

final readonly class DatabaseRecordings implements Recordings
{
    public function __construct(private ExtensionTables $tables) {}

    public function save(ExtensionRecording $recording): void
    {
        $this->tables->transactions()->run(function () use ($recording): void {
            $database = $this->tables->database();
            $recording->saved($database->insert('extension_recordings', [
                'extension' => $recording->extension(),
                'source' => $recording->source(),
                'what' => $recording->what(),
                'outcome' => $recording->outcome(),
                'message' => $recording->message(),
                'data' => Row::written($recording->data()),
                'recorded_at' => $recording->recordedAt(),
            ]));
            // Each save lets the old ones go: past their day, and past the extension's share.
            $this->forgetBefore($recording->recordedAt()->sub(new \DateInterval('PT' . self::KEPT_HOURS . 'H')));
            LatestRows::keep($database, 'extension_recordings', $recording->extension(), self::KEPT);
        });
    }

    public function recent(string $extension): array
    {
        return array_map(self::recording(...), $this->tables->database()->rows('SELECT * FROM {extension_recordings} WHERE extension = ? ORDER BY id DESC LIMIT ?', [$extension, self::KEPT]));
    }

    public function find(string $extension, int $id): ?ExtensionRecording
    {
        $row = $this->tables->database()->rows('SELECT * FROM {extension_recordings} WHERE extension = ? AND id = ?', [$extension, $id])[0] ?? null;

        return $row === null ? null : self::recording($row);
    }

    public function delete(ExtensionRecording $recording): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_recordings} WHERE id = ?', [$recording->id()]);
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_recordings} WHERE recorded_at < ?', [$before]);
    }

    public function forgetMentioning(string $text): void
    {
        RowsHoldingEmail::forget($this->tables->database(), 'extension_recordings', ['what', 'message', 'data'], $text);
    }

    public function forgetExtension(string $extension): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_recordings} WHERE extension = ?', [$extension]);
    }

    /** @param array<string, mixed> $row */
    private static function recording(array $row): ExtensionRecording
    {
        $row = new Row($row);

        return new ExtensionRecording($row->text('extension'), $row->text('source'), $row->text('what'), $row->text('outcome'), $row->textOrNull('message'), $row->map('data'), $row->moment('recorded_at'), $row->int('id'));
    }
}
