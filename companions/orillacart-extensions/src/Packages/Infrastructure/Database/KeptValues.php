<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Privacy\HeldEmail;
use Psr\Clock\ClockInterface;

/**
 * What extensions keep for a while, as text in a table of the companion's: the values of `cache.*` and the answers of
 * routes that declare `cache`. A row for each key, so two requests at once each keep theirs, and an erasure finds them
 * all. What visitors send may be in a key, so an extension's area holds a fixed number of values and of bytes: a new one
 * takes the place of those that end soonest, and none is ever refused.
 *
 * A script keeps a value wherever it runs, also while an order is placed: a row written there would stay locked until
 * the order is, and every other shopper's run that keeps the same key would wait. So what is kept in a transaction
 * waits here until it ends, saved or dropped, and this request reads it from here meanwhile.
 */
final class KeptValues
{
    /** The area of an extension's `cache.*`; a route's is a hash of the route. */
    public const string CACHE = 'cache';
    /** The area of what an extension's runs that only read keep (ReadersCache). */
    public const string NOTES = 'notes';

    /** @var array<string, array<array-key, ?array{value: string, ends: \DateTimeImmutable, bytes: int}>> by extension and area, then name; null: to be dropped */
    private array $waiting = [];

    public function __construct(
        private readonly ExtensionTables $tables,
        private readonly ClockInterface $clock,
    ) {}

    public function get(string $extension, string $area, string $name): ?string
    {
        $waiting = $this->waiting[self::in($extension, $area)] ?? [];
        if (\array_key_exists($name, $waiting)) {
            return $waiting[$name] !== null && $waiting[$name]['ends'] > $this->clock->now() ? $waiting[$name]['value'] : null;
        }
        $rows = $this->tables->database()->rows('SELECT value FROM {extension_kept} WHERE extension = ? AND area = ? AND hash = ? AND ends_at > ?', [$extension, $area, self::hash($name), $this->clock->now()]);

        return $rows === [] ? null : new Row($rows[0])->text('value');
    }

    /**
     * @param int $most  how many values the area holds
     * @param int $bytes how many bytes of them
     */
    public function put(string $extension, string $area, string $name, string $value, int $seconds, int $most, int $bytes): void
    {
        $in = self::in($extension, $area);
        unset($this->waiting[$in][$name]);
        $this->waiting[$in][$name] = ['value' => $value, 'ends' => $this->clock->now()->modify('+' . max(1, $seconds) . ' seconds'), 'bytes' => \strlen($name) + \strlen($value)];
        // What waits is held in memory: no more of it than the area holds.
        while (\count($this->waiting[$in]) > $most || array_sum(array_column($this->waiting[$in], 'bytes')) > $bytes) {
            $this->waiting[$in] = \array_slice($this->waiting[$in], 1, null, true);
        }
        $this->tables->transactions()->afterwards(fn() => $this->save($extension, $area, $name, $most, $bytes));
    }

    private function save(string $extension, string $area, string $name, int $most, int $bytes): void
    {
        $in = self::in($extension, $area);
        $kept = $this->waiting[$in][$name] ?? null;
        unset($this->waiting[$in][$name]);
        // Kept twice in one transaction, or forgotten after: the last of them is what is saved.
        if ($kept === null) {
            return;
        }
        $this->makeRoom($extension, $area, self::hash($name), $most - 1, $bytes - $kept['bytes']);
        $this->tables->database()->execute(
            'INSERT INTO {extension_kept} (extension, area, hash, name, value, bytes, ends_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), bytes = VALUES(bytes), ends_at = VALUES(ends_at)',
            [$extension, $area, self::hash($name), $name, $kept['value'], $kept['bytes'], $kept['ends']],
        );
    }

    public function forget(string $extension, string $area, string $name): void
    {
        $in = self::in($extension, $area);
        $this->waiting[$in][$name] = null;
        $this->tables->transactions()->afterwards(function () use ($extension, $area, $name, $in): void {
            // Kept again since, in the same transaction: that is what stands.
            if (($this->waiting[$in][$name] ?? null) === null) {
                unset($this->waiting[$in][$name]);
                $this->drop($extension, $area, [self::hash($name)]);
            }
        });
    }

    /** What the extension keeps that holds the email, in a value or in the key it is kept by. */
    public function forgetMentioning(string $extension, string $email): void
    {
        // The keys first and then each value alone: together they may be more than a request holds.
        foreach ($this->tables->database()->rows('SELECT area, hash FROM {extension_kept} WHERE extension = ?', [$extension]) as $key) {
            $key = new Row($key);
            foreach ($this->tables->database()->rows('SELECT name, value FROM {extension_kept} WHERE extension = ? AND area = ? AND hash = ?', [$extension, $key->text('area'), $key->text('hash')]) as $kept) {
                $kept = new Row($kept);
                if (HeldEmail::in($kept->text('name'), $email) || HeldEmail::in($kept->text('value'), $email)) {
                    $this->drop($extension, $key->text('area'), [$key->text('hash')]);
                }
            }
        }
    }

    public function forgetExtension(string $extension): void
    {
        $this->waiting = array_filter($this->waiting, static fn(string $in): bool => !str_starts_with($in, self::in($extension, '')), \ARRAY_FILTER_USE_KEY);
        $this->tables->database()->execute('DELETE FROM {extension_kept} WHERE extension = ?', [$extension]);
    }

    public function forgetEnded(): void
    {
        $this->tables->database()->execute('DELETE FROM {extension_kept} WHERE ends_at <= ?', [$this->clock->now()]);
    }

    /** Drops what ends soonest until the others are at most so many: a tenth more than needed, so the next few find room. */
    private function makeRoom(string $extension, string $area, string $for, int $most, int $bytes): void
    {
        $database = $this->tables->database();
        $held = new Row($database->rows('SELECT COUNT(*) AS kept, COALESCE(SUM(bytes), 0) AS bytes FROM {extension_kept} WHERE extension = ? AND area = ? AND hash <> ?', [$extension, $area, $for])[0] ?? []);
        $count = $held->int('kept');
        $size = $held->int('bytes');
        if ($count <= $most && $size <= $bytes) {
            return;
        }
        $drop = [];
        foreach ($database->rows('SELECT hash, bytes FROM {extension_kept} WHERE extension = ? AND area = ? AND hash <> ? ORDER BY ends_at, hash', [$extension, $area, $for]) as $row) {
            if ($count <= $most * 0.9 && $size <= $bytes * 0.9) {
                break;
            }
            $row = new Row($row);
            $drop[] = $row->text('hash');
            --$count;
            $size -= $row->int('bytes');
        }
        // In one order, so two requests that make room at once wait for each other and do not lock crosswise.
        sort($drop);
        $this->drop($extension, $area, $drop);
    }

    /** @param list<string> $hashes */
    private function drop(string $extension, string $area, array $hashes): void
    {
        if ($hashes !== []) {
            $this->tables->database()->execute('DELETE FROM {extension_kept} WHERE extension = ? AND area = ? AND hash IN (?)', [$extension, $area, $hashes]);
        }
    }

    private static function in(string $extension, string $area): string
    {
        return $extension . '|' . $area;
    }

    private static function hash(string $name): string
    {
        return hash('sha256', $name);
    }
}
