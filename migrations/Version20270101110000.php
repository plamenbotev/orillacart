<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Which notes of an order stay when its customer is erased; a price change's reason may go then (PLAN 1510). */
final class Version20270101110000 extends Migration
{
    public function getDescription(): string
    {
        return 'Which notes of an order stay when its customer is erased';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('order_notes', 'kept')) {
            $this->addSql('ALTER TABLE {prefix}order_notes ADD kept TINYINT DEFAULT 0 NOT NULL');
        }
        if (!$this->hasColumn('order_adjustments', 'version')) {
            $this->addSql('ALTER TABLE {prefix}order_adjustments ADD version INT DEFAULT 1 NOT NULL');
        }
        if (!$this->hasColumn('refunds', 'reason_goes')) {
            $this->addSql('ALTER TABLE {prefix}refunds ADD reason_goes TINYINT DEFAULT 0 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}order_notes DROP kept');
        $this->addSql('ALTER TABLE {prefix}order_adjustments DROP version');
        $this->addSql('ALTER TABLE {prefix}refunds DROP reason_goes');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
