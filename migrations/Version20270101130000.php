<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** The customer groups a coupon is kept for; none: everyone (PLAN 1516). */
final class Version20270101130000 extends Migration
{
    public function getDescription(): string
    {
        return 'The customer groups a coupon is kept for';
    }

    public function up(Schema $schema): void
    {
        // JSON columns take no default: added empty, filled, then required.
        if (!$this->hasColumn('coupons', 'group_ids')) {
            $this->addSql('ALTER TABLE {prefix}coupons ADD group_ids JSON DEFAULT NULL');
        }
        $this->addSql("UPDATE {prefix}coupons SET group_ids = '[]' WHERE group_ids IS NULL");
        $this->addSql('ALTER TABLE {prefix}coupons MODIFY group_ids JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}coupons DROP group_ids');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
