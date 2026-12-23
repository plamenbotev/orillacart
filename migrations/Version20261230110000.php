<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The index a filter's count reads holds how a value's label starts, not the whole label: with it the index was
 * longer than a database of 8 KB pages takes, and the shop could not be installed on one (PLAN 1340).
 */
final class Version20261230110000 extends Migration
{
    public function getDescription(): string
    {
        return 'The search index: a shorter index of the values, for databases of 8 KB pages';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('search_values')) {
            return;
        }
        // One statement, so a run cut off halfway leaves the index before or this one.
        if (!$this->hasColumn('search_values', 'spelling')) {
            $this->addSql("ALTER TABLE {prefix}search_values ADD spelling VARCHAR(40) DEFAULT '' NOT NULL, DROP INDEX search_value_filtered, ADD INDEX search_value_filtered (facet, value, variant_id, product_id, spelling, in_stock, price)");
        }
        $this->addSql('UPDATE {prefix}search_values SET spelling = LEFT(label, 40)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}search_values DROP INDEX search_value_filtered, ADD INDEX search_value_filtered (facet, value, variant_id, product_id, label(40), in_stock, price), DROP spelling');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
