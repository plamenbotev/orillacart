<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The search index keeps every option value with a variant (PLAN 1031): one the whole product offers, kept once
 * without a variant until now, is kept with each of the product's variants, and the table's indexes are the three
 * a search reads instead of the rows. The values are moved here, so the shop's filters hold from the first
 * request after the upgrade, with no index to build again.
 */
final class Version20261216100000 extends Migration
{
    /** The values that stay the product's own, without a variant. */
    private const string OF_THE_PRODUCT = "'category', 'brand', 'tag', 'sku'";

    public function getDescription(): string
    {
        return 'The search index: option values with each variant, and the indexes a search reads';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('search_values')) {
            return;
        }
        // Both statements may run again after a run cut off halfway: the first adds only what is not there yet.
        $this->addSql(
            'INSERT INTO {prefix}search_values (product_id, variant_id, facet, value, label, labels)
             SELECT f.product_id, v.variant_id, f.facet, f.value, f.label, f.labels
             FROM {prefix}search_values f JOIN {prefix}search_variants v ON v.product_id = f.product_id
             WHERE f.variant_id IS NULL AND f.facet NOT IN (' . self::OF_THE_PRODUCT . ')
               AND NOT EXISTS (SELECT 1 FROM {prefix}search_values own WHERE own.product_id = f.product_id AND own.variant_id = v.variant_id AND own.facet = f.facet AND own.value = f.value)',
        );
        $this->addSql('DELETE FROM {prefix}search_values WHERE variant_id IS NULL AND facet NOT IN (' . self::OF_THE_PRODUCT . ')');
        foreach (['search_value_counted' => 'facet, value, variant_id, product_id, label(40)', 'search_value_variant' => 'variant_id, facet, value', 'search_value_of_product' => 'product_id, facet, value'] as $index => $columns) {
            if (!$this->hasIndex('search_values', $index)) {
                $this->addSql("CREATE INDEX {$index} ON {prefix}search_values ({$columns})");
            }
        }
        foreach (['search_value_facet', 'search_value_product'] as $index) {
            if ($this->hasIndex('search_values', $index)) {
                $this->addSql("DROP INDEX {$index} ON {prefix}search_values");
            }
        }
    }

    public function down(Schema $schema): void
    {
        // The values stay with their variants, which the search before this also found them by.
        $this->addSql('CREATE INDEX search_value_facet ON {prefix}search_values (facet, value, product_id)');
        $this->addSql('CREATE INDEX search_value_product ON {prefix}search_values (product_id, facet)');
        foreach (['search_value_counted', 'search_value_variant', 'search_value_of_product'] as $index) {
            $this->addSql("DROP INDEX {$index} ON {prefix}search_values");
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
