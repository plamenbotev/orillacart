<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\FailedFunction;

final readonly class DatabaseFailures implements Failures
{
    public function __construct(private ExtensionTables $tables) {}

    public function knownSince(string $extension, string $what, \DateTimeImmutable $since): bool
    {
        return $this->tables->database()->rows('SELECT times FROM {extension_failures} WHERE extension = ? AND what = ? AND last_at > ?', [$extension, self::cut($what), $since]) !== [];
    }

    public function record(string $extension, string $what, \DateTimeImmutable $at): void
    {
        $this->tables->database()->execute('INSERT INTO {extension_failures} (extension, what, times, first_at, last_at) VALUES (?, ?, 1, ?, ?) ON DUPLICATE KEY UPDATE times = times + 1, last_at = GREATEST(last_at, VALUES(last_at))', [$extension, self::cut($what), $at, $at]);
    }

    public function since(\DateTimeImmutable $since): array
    {
        return self::read($this->tables->database()->rows('SELECT * FROM {extension_failures} WHERE last_at > ? ORDER BY last_at DESC, extension, what', [$since]));
    }

    public function takeUntold(string $extension, \DateTimeImmutable $quiet, \DateTimeImmutable $now): array
    {
        $database = $this->tables->database();
        $rows = $database->rows('SELECT * FROM {extension_failures} WHERE extension = ? ORDER BY last_at DESC, what FOR UPDATE', [$extension]);
        $told = array_filter(array_map(static fn(array $row): ?\DateTimeImmutable => new Row($row)->textOrNull('told_at') === null ? null : new Row($row)->moment('told_at'), $rows));
        $last = $told === [] ? null : max($told);
        if ($last !== null && $last > $quiet) {
            return [];
        }
        $untold = array_values(array_filter($rows, static fn(array $row): bool => $last === null || new Row($row)->moment('last_at') > $last));
        if ($untold !== []) {
            $database->execute('UPDATE {extension_failures} SET told_at = ? WHERE extension = ?', [$now, $extension]);
        }

        return self::read($untold);
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_failures} WHERE last_at < ?', [$before]);
    }

    public function forgetExtension(string $extension): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_failures} WHERE extension = ?', [$extension]);
    }

    private static function cut(string $what): string
    {
        return mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<FailedFunction>
     */
    private static function read(array $rows): array
    {
        return array_map(static function (array $row): FailedFunction {
            $row = new Row($row);

            return new FailedFunction($row->text('extension'), $row->text('what'), $row->int('times'), $row->moment('first_at'), $row->moment('last_at'));
        }, $rows);
    }
}
