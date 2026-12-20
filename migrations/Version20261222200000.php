<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A refund of items the shop makes outside a return remembers what it kept back of the coupons those items no
 * longer earn, as a return does, so a later refund or return does not keep it back again (PLAN 1157).
 */
final class Version20261222200000 extends Migration
{
    public function getDescription(): string
    {
        return 'Refunds keep what they kept back of the coupons';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('refunds', 'coupons_taken')) {
            $this->addSql('ALTER TABLE {prefix}refunds ADD coupons_taken NUMERIC(19, 4) DEFAULT \'0.0000\' NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}refunds DROP coupons_taken');
    }
}
