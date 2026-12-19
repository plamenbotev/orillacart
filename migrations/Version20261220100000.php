<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * Two writers cannot overwrite each other (design 79, PLAN 1070): every table of a record that is changed after it
 * is made has a version, counted up by each save, so a save of a copy someone else changed meanwhile is refused
 * instead of undoing their change. Rows there are now start at 1. The extensions' packages already have a column
 * called version (the extension's own), so theirs is called revision.
 */
final class Version20261220100000 extends Migration
{
    private const array TABLES = [
        'abandoned_carts' => 'version', 'agent_checkouts' => 'version', 'agent_links' => 'version', 'api_keys' => 'version',
        'attribute_options' => 'version', 'attribute_sets' => 'version', 'attributes' => 'version', 'carriers' => 'version',
        'cart_lines' => 'version', 'carts' => 'version', 'consignments' => 'version', 'coupon_redemptions' => 'version',
        'coupons' => 'version', 'customer_groups' => 'version', 'download_grants' => 'version', 'email_templates' => 'version',
        'extension_objects' => 'version', 'extension_values' => 'version', 'form_uploads' => 'version', 'forms' => 'version',
        'gift_cards' => 'version', 'invoice_counters' => 'version', 'newsletter_subscribers' => 'version', 'oauth_tokens' => 'version',
        'order_lines' => 'version', 'order_notes' => 'version', 'order_taxes' => 'version', 'orders' => 'version',
        'package_files' => 'version', 'packages' => 'revision', 'payment_methods' => 'version', 'payments' => 'version',
        'pending_accounts' => 'version', 'price_rules' => 'version', 'product_downloads' => 'version', 'product_imports' => 'version',
        'products' => 'version', 'refunds' => 'version', 'returns' => 'version', 'search_category_filters' => 'version',
        'search_filters' => 'version', 'shipping_classes' => 'version', 'shipping_rates' => 'version', 'stock_levels' => 'version',
        'stockrooms' => 'version', 'tax_exemptions' => 'version', 'tax_groups' => 'version', 'tax_rates' => 'version',
        'variations' => 'version', 'webhooks' => 'version',
    ];

    public function getDescription(): string
    {
        return 'A version on every record changed after it is made, so two writers cannot overwrite each other';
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
