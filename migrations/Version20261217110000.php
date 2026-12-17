<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The sorts by price read a page from an index (PLAN 1037). A product's document says that it has no price, and
 * holds its highest price turned round, so "the cheapest first" and "the dearest first", each with what has no
 * price last and one price by name, are orders an index keeps: sorting by "price IS NULL", or by a price
 * downwards and then a name upwards, had the database read and sort every product for each page. Both are filled
 * in here, so the sorts hold from the first request after the upgrade.
 */
final class Version20261217110000 extends Migration
{
    private const array INDEXES = [
        'search_cheapest' => 'original, unpriced, price_min, title',
        'search_dearest' => 'original, unpriced, price_down, title',
    ];
    private const array BEFORE = [
        'search_by_price' => 'original, price_min, title',
        'search_by_price_max' => 'original, price_max, title',
    ];

    public function getDescription(): string
    {
        return 'The search index: what the sorts by price read, in an index each';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('search_documents')) {
            return;
        }
        // Every statement may run again after a run cut off halfway.
        if (!$this->hasColumn('search_documents', 'unpriced')) {
            $this->addSql('ALTER TABLE {prefix}search_documents ADD unpriced TINYINT(1) DEFAULT 0 NOT NULL');
        }
        if (!$this->hasColumn('search_documents', 'price_down')) {
            $this->addSql('ALTER TABLE {prefix}search_documents ADD price_down NUMERIC(12, 4) DEFAULT NULL');
        }
        $this->addSql('UPDATE {prefix}search_documents SET unpriced = (price_min IS NULL), price_down = -price_max');
        foreach (self::INDEXES as $index => $columns) {
            if (!$this->hasIndex('search_documents', $index)) {
                $this->addSql("CREATE INDEX {$index} ON {prefix}search_documents ({$columns})");
            }
        }
        foreach (array_keys(self::BEFORE) as $index) {
            if ($this->hasIndex('search_documents', $index)) {
                $this->addSql("DROP INDEX {$index} ON {prefix}search_documents");
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::BEFORE as $index => $columns) {
            $this->addSql("CREATE INDEX {$index} ON {prefix}search_documents ({$columns})");
        }
        foreach (array_keys(self::INDEXES) as $index) {
            $this->addSql("DROP INDEX {$index} ON {prefix}search_documents");
        }
        $this->addSql('ALTER TABLE {prefix}search_documents DROP unpriced, DROP price_down');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
