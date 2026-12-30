<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Which add-on made a coupon: it takes back only its own, and the owner's list leaves them out (PLAN 1513). */
final class Version20270101120000 extends Migration
{
    public function getDescription(): string
    {
        return 'Which add-on made a coupon';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('coupons', 'made_by')) {
            $this->addSql('ALTER TABLE {prefix}coupons ADD made_by VARCHAR(64) DEFAULT NULL, ADD INDEX coupon_made_by (made_by)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}coupons DROP INDEX coupon_made_by, DROP made_by');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
