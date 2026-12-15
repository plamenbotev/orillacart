<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The reports know where an order came from (PLAN 696): the sales report splits sales between the shop's own
 * checkout and each AI agent's platform. Orders counted before say nothing until they change or the reports are
 * built again.
 */
final class Version20261215130000 extends Migration
{
    public function getDescription(): string
    {
        return 'Where a counted order came from';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasColumn('report_orders', 'source')) {
            return;
        }
        $this->addSql("ALTER TABLE {prefix}report_orders ADD source VARCHAR(100) DEFAULT '' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}report_orders DROP source');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
