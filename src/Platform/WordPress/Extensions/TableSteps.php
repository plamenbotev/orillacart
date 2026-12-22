<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Tables;

/**
 * Runs the steps of an add-on's tables that a site has not run, one after the other, and keeps each as it ends: MySQL
 * keeps a change to a table at once, so what is done cannot be taken back with a step that fails after it.
 *
 * A step is written down before it runs. One that was cut off (the server stopped) may have been done or not: it runs
 * again, and the database's answer that the change is there already then means it was done.
 */
final readonly class TableSteps
{
    /** MySQL's answers that a change to a table was made before: the table, column or index is there, or gone. */
    private const array MADE_ALREADY = [1050, 1051, 1060, 1061, 1091];

    /**
     * @param \Closure(string): void     $execute runs one statement
     * @param \Closure(KeptTables): void $save
     * @param string $options what ends a CREATE TABLE: its engine and character set
     */
    public function __construct(
        private \Closure $execute,
        private \Closure $save,
        private string $options,
    ) {}

    /** @throws TablesNotReady when a step fails, once that is kept */
    public function run(Tables $tables, TableNames $names, KeptTables $kept, string $plugin, int $now): void
    {
        $hashes = KeptTables::hashes($tables);
        // The steps already run are kept as they say now: one that changed was told of once.
        $done = [...\array_slice($hashes, 0, \count($kept->done)), ...\array_slice($kept->done, \count($hashes))];
        foreach (\array_slice($tables->steps, \count($done), null, true) as $step => $sql) {
            $cutOff = $kept->running === $step;
            ($this->save)(new KeptTables($plugin, $done, $step));
            try {
                ($this->execute)($names->fill($sql) . (preg_match('/\A\s*CREATE\s+TABLE\b/i', $sql) === 1 ? ' ' . $this->options : ''));
            } catch (\Throwable $e) {
                if (!$cutOff || !\in_array($e->getCode(), self::MADE_ALREADY, true)) {
                    ($this->save)(new KeptTables($plugin, $done, null, ['step' => $step, 'hash' => $hashes[$step - 1], 'message' => mb_substr($e->getMessage(), 0, 500), 'at' => $now]));

                    throw new TablesNotReady(\sprintf('step %d failed: %s', $step, $e->getMessage()), 0, $e);
                }
            }
            $done[] = $hashes[$step - 1];
        }
        ($this->save)(new KeptTables($plugin, $done));
    }
}
