<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The search index keeps a variant's price and stock with each of its option values (PLAN 1032), so a filter's
 * count within a price range, or of what is in stock, reads them in the index it counts from instead of asking
 * every value for its variant. They are filled in here, so the counts hold from the first request after the
 * upgrade. The sorts by price and by name get indexes that hold all they read.
 */
final class Version20261216180000 extends Migration
{
    private const array DOCUMENT_INDEXES = [
        'search_by_price' => 'original, price_min, title',
        'search_by_price_max' => 'original, price_max, title',
        'search_by_name' => 'original, title',
    ];

    public function getDescription(): string
    {
        return 'The search index: price and stock with each option value, and indexes for the sorts by price and name';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('search_values') || !$this->hasTable('search_documents')) {
            return;
        }
        // Every statement may run again after a run cut off halfway.
        if (!$this->hasColumn('search_values', 'price')) {
            $this->addSql('ALTER TABLE {prefix}search_values ADD price NUMERIC(12, 4) DEFAULT NULL');
        }
        if (!$this->hasColumn('search_values', 'in_stock')) {
            $this->addSql('ALTER TABLE {prefix}search_values ADD in_stock TINYINT(1) DEFAULT 0 NOT NULL');
        }
        $this->addSql('UPDATE {prefix}search_values f JOIN {prefix}search_variants v ON v.variant_id = f.variant_id SET f.price = v.price, f.in_stock = v.in_stock');
        if (!$this->hasIndex('search_values', 'search_value_filtered')) {
            $this->addSql('CREATE INDEX search_value_filtered ON {prefix}search_values (facet, value, variant_id, product_id, label(40), in_stock, price)');
        }
        if ($this->hasIndex('search_values', 'search_value_counted')) {
            $this->addSql('DROP INDEX search_value_counted ON {prefix}search_values');
        }
        foreach (self::DOCUMENT_INDEXES as $index => $columns) {
            if (!$this->hasIndex('search_documents', $index)) {
                $this->addSql("CREATE INDEX {$index} ON {prefix}search_documents ({$columns})");
            }
        }
        foreach (['search_price', 'search_price_max'] as $index) {
            if ($this->hasIndex('search_documents', $index)) {
                $this->addSql("DROP INDEX {$index} ON {prefix}search_documents");
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX search_value_counted ON {prefix}search_values (facet, value, variant_id, product_id, label(40))');
        $this->addSql('DROP INDEX search_value_filtered ON {prefix}search_values');
        $this->addSql('ALTER TABLE {prefix}search_values DROP price, DROP in_stock');
        $this->addSql('CREATE INDEX search_price ON {prefix}search_documents (price_min)');
        $this->addSql('CREATE INDEX search_price_max ON {prefix}search_documents (price_max)');
        foreach (array_keys(self::DOCUMENT_INDEXES) as $index) {
            $this->addSql("DROP INDEX {$index} ON {prefix}search_documents");
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
