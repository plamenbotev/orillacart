<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * Refunds say when the shop last asked their provider how they stand (PLAN 1081), and the hourly check takes the
 * least recently asked first: fifty that cannot be asked about no longer keep the newer ones from being checked.
 */
final class Version20261220120000 extends Migration
{
    public function getDescription(): string
    {
        return 'Refunds: when the provider was last asked about each';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('refunds')) {
            return;
        }
        // Every statement may run again after a run cut off halfway.
        if (!$this->hasColumn('refunds', 'checked_at')) {
            $this->addSql('ALTER TABLE {prefix}refunds ADD checked_at DATETIME DEFAULT NULL');
        }
        if (!$this->hasIndex('refunds', 'refund_open')) {
            $this->addSql('CREATE INDEX refund_open ON {prefix}refunds (status, checked_at)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX refund_open ON {prefix}refunds');
        $this->addSql('ALTER TABLE {prefix}refunds DROP checked_at');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
