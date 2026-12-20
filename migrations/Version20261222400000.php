<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The reports mark each customer's first paid order as they write the orders' facts (PLAN 1034): telling it order
 * by order took most of a year's report in a large shop. There are no shops with orders yet, so none are marked
 * here; a reports rebuild marks what a test site holds.
 */
final class Version20261222400000 extends Migration
{
    public function getDescription(): string
    {
        return 'The reports: each customer\'s first paid order marked';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('report_orders') || $this->hasColumn('report_orders', 'first_paid')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}report_orders ADD first_paid TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}report_orders DROP first_paid');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
