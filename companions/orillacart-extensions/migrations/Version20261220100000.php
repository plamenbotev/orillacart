<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * Two writers cannot overwrite each other (design 79, PLAN 1070): the extensions' records that are changed after
 * they are made have a version, counted up by each save, as the core's have. The packages already have a column
 * called version (the extension's own), so theirs is called revision.
 */
final class Version20261220100000 extends Migration
{
    private const array TABLES = [
        'extension_objects' => 'version', 'extension_values' => 'version', 'package_files' => 'version', 'packages' => 'revision',
    ];

    public function getDescription(): string
    {
        return 'A version on the extensions\' records changed after they are made';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table => $column) {
            // Each table on its own, and only once: a run cut off halfway may run again.
            if ($this->hasTable($table) && !$this->hasColumn($table, $column)) {
                $this->addSql("ALTER TABLE {prefix}{$table} ADD {$column} INT DEFAULT 1 NOT NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $table => $column) {
            $this->addSql("ALTER TABLE {prefix}{$table} DROP {$column}");
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
