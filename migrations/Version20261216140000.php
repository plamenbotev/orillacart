<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The reports tell a customer's first paid order by an index alone (PLAN 1033): the one of a customer's orders by
 * when they were placed also says which of them count, so no order's row is read to learn it.
 */
final class Version20261216140000 extends Migration
{
    public function getDescription(): string
    {
        return 'The reports: the index that tells a customer\'s first paid order';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('report_orders')) {
            return;
        }
        if (!$this->hasIndex('report_orders', 'report_order_first')) {
            $this->addSql('CREATE INDEX report_order_first ON {prefix}report_orders (customer_key, counted, placed_at)');
        }
        if ($this->hasIndex('report_orders', 'report_order_customer')) {
            $this->addSql('DROP INDEX report_order_customer ON {prefix}report_orders');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX report_order_customer ON {prefix}report_orders (customer_key, placed_at)');
        $this->addSql('DROP INDEX report_order_first ON {prefix}report_orders');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
