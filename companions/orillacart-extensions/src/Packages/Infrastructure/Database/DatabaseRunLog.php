<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\RunShares;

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
            foreach (RunShares::KEPT as [$outcomes, $most]) {
                LatestRows::keep($this->tables->database(), 'extension_runs', $extension, $most, ['outcome', $outcomes]);
            }
        }
    }

    public function recent(string $extension, int $limit = 50): array
    {
        $limit = max(1, min($limit, self::MOST_RECENT));
        $shares = [];
        foreach (RunShares::KEPT as [$outcomes]) {
            $runs = [];
            foreach ($this->tables->database()->rows('SELECT * FROM {extension_runs} WHERE extension = ? AND outcome IN (?) ORDER BY id DESC LIMIT ?', [$extension, $outcomes, $limit]) as $row) {
                $row = new Row($row);
                $runs[$row->int('id')] = new ExtensionRun($row->text('what'), $row->text('outcome'), $row->textOrNull('message'), $row->map('used'), $row->moment('ran_at'));
            }
            $shares[] = $runs;
        }

        return RunShares::latest($shares, $limit);
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_runs} WHERE ran_at < ?', [$before]);
    }

    public function forgetWords(): void
    {
        $this->tables->database()->execute("UPDATE {extension_runs} SET message = NULL, used = JSON_REMOVE(used, '$.log') WHERE message IS NOT NULL OR JSON_EXTRACT(used, '$.log') IS NOT NULL");
    }

    public function forgetExtension(string $extension): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_runs} WHERE extension = ?', [$extension]);
    }
}
