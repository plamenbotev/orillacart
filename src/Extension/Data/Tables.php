<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * The tables of an add-on's own, made and changed by numbered steps the shop runs once on each site
 * (Registry::tables()):
 *
 *     new Tables('bookings', __FILE__, [
 *         1 => 'CREATE TABLE {appointments} (id INT AUTO_INCREMENT PRIMARY KEY, order_id INT NOT NULL, at DATETIME NOT NULL)',
 *         2 => 'ALTER TABLE {appointments} ADD note VARCHAR(200) NULL',
 *     ])
 *
 * A step is one statement on one of the add-on's tables, named in braces: CREATE, ALTER or DROP TABLE, CREATE INDEX,
 * INSERT, UPDATE or DELETE. A CREATE TABLE ends with the bracket that closes its columns: the shop adds the engine
 * and the site's character set. Steps are only added, never changed: a site that has run one does not run it again.
 * Since version 42.
 */
final readonly class Tables
{
    /** The add-on's and a table's name together, so that the whole fits in MySQL's 64 characters on every site. */
    private const int LONGEST = 32;
    private const string TABLE = '\{[a-z][a-z0-9_]*\}';

    /**
     * @param string $name the add-on's, unique in the shop and never changed, as its tables are found by it: lowercase letters and digits, from a letter
     * @param string $file the plugin's main file, __FILE__ there: when that plugin is deleted, its tables go
     * @param array<int, string> $steps SQL by number: 1, 2, 3…
     */
    public function __construct(
        public string $name,
        public string $file,
        public array $steps,
    ) {
        if (preg_match('/\A[a-z][a-z0-9]*\z/', $name) !== 1) {
            throw new \LogicException(\sprintf('The tables\' name "%s" is not made of lowercase letters and digits, from a letter.', $name));
        }
        if ($steps === [] || array_keys($steps) !== range(1, \count($steps))) {
            throw new \LogicException(\sprintf('The steps of the tables of "%s" are not numbered 1, 2, 3 and on.', $name));
        }
        foreach ($steps as $number => $sql) {
            if (!self::isStep($sql)) {
                throw new \LogicException(\sprintf('Step %d of the tables of "%s" is not one statement the shop runs on a table of the add-on\'s, such as CREATE TABLE {appointments} (…).', $number, $name));
            }
        }
        foreach ($this->names() as $table) {
            if (\strlen($name . '_' . $table) > self::LONGEST) {
                throw new \LogicException(\sprintf('"%s_%s" is longer than %d characters: give the table a shorter name.', $name, $table, self::LONGEST));
            }
        }
    }

    /** @return list<string> the tables the steps name */
    public function names(): array
    {
        preg_match_all('/\{([a-z][a-z0-9_]*)\}/', implode("\n", $this->steps), $found);

        return array_values(array_unique($found[1]));
    }

    private static function isStep(string $sql): bool
    {
        $on = array_map(static fn(string $words): string => str_replace([' ', 'TABLE_NAME'], ['\s+', self::TABLE], $words), [
            'CREATE TABLE( IF NOT EXISTS)? TABLE_NAME\s*\(.+\)',
            'ALTER TABLE TABLE_NAME .+',
            'DROP TABLE( IF EXISTS)? TABLE_NAME',
            'CREATE( UNIQUE| FULLTEXT)? INDEX \w+ ON TABLE_NAME\s*\(.+\)',
            'INSERT INTO TABLE_NAME\s*\S.*',
            'UPDATE TABLE_NAME .+',
            'DELETE FROM TABLE_NAME( .+)?',
        ]);

        return preg_match('/\A\s*(?:' . implode('|', $on) . ')\s*\z/isD', $sql) === 1;
    }
}
