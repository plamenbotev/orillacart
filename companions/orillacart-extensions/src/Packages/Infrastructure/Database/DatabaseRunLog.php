<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;

final readonly class DatabaseRunLog implements RunLog
{
    private const int MOST_MESSAGE = 2000;
    private const int MOST_RECENT = 200;

    public function __construct(private ExtensionTables $tables) {}

    public function record(string $extension, string $what, string $outcome, ?string $message, array $used, \DateTimeImmutable $at): void
    {
        $this->tables->database()->insert('extension_runs', [
            'extension' => $extension,
            'what' => mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH),
            'outcome' => $outcome,
            'message' => $message === null ? null : mb_substr($message, 0, self::MOST_MESSAGE),
            'used' => Row::written($used),
            'ran_at' => $at,
        ]);
        // Now and then, the rows past the extension's share go; the retention task takes the old ones by date.
        if (random_int(1, 25) === 1) {
            LatestRows::keep($this->tables->database(), 'extension_runs', $extension, self::KEPT);
        }
    }

    public function recent(string $extension, int $limit = 50): array
    {
        return array_map(static function (array $row): ExtensionRun {
            $row = new Row($row);

            return new ExtensionRun($row->text('what'), $row->text('outcome'), $row->textOrNull('message'), $row->map('used'), $row->moment('ran_at'));
        }, $this->tables->database()->rows('SELECT * FROM {extension_runs} WHERE extension = ? ORDER BY id DESC LIMIT ?', [$extension, max(1, min($limit, self::MOST_RECENT))]));
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_runs} WHERE ran_at < ?', [$before]);
    }

    public function forgetMentioning(string $text): void
    {
        RowsHoldingEmail::forget($this->tables->database(), 'extension_runs', ['what', 'message', 'used'], $text);
    }

    public function forgetExtension(string $extension): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_runs} WHERE extension = ?', [$extension]);
    }
}
